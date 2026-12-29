#!/bin/bash
# SNEP 3 recovery container entrypoint.
# Prepares the database, deploys the Asterisk configuration from the SNEP
# templates and fixes permissions before supervisord starts Apache/Asterisk.

set -e

WEBROOT=/var/www/html/snep
SNEP_SETUP=/etc/snep/setup.conf
DB_HOST="${DB_HOST:-db}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-snep}"
DB_USER="${DB_USER:-snep}"
DB_PASS="${DB_PASS:?DB_PASS obrigatorio (defina MARIADB_PASSWORD em docker/.env)}"

# MariaDB 13+ ships mariadb/mariadb-admin; older images ship mysql/mysqladmin.
if command -v mariadb >/dev/null 2>&1; then
    MYSQL_CLI="mariadb"
    MYSQLADMIN_CLI="mariadb-admin"
else
    MYSQL_CLI="mysql"
    MYSQLADMIN_CLI="mysqladmin"
fi
MYSQL="${MYSQL_CLI} -h ${DB_HOST} -P ${DB_PORT} -u ${DB_USER} -p${DB_PASS}"

log() { echo "[snep-entrypoint] $*"; }

wait_for_db() {
    log "waiting for database at ${DB_HOST}:${DB_PORT} ..."
    for i in $(seq 1 60); do
        if ${MYSQLADMIN_CLI} ping -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" -p"${DB_PASS}" --silent 2>/dev/null; then
            log "database is up"
            return 0
        fi
        sleep 2
    done
    log "ERROR: database did not become ready"
    exit 1
}

install_database() {
    local tables
    tables=$($MYSQL -N -e "SHOW TABLES LIKE 'users'" "${DB_NAME}" 2>/dev/null | wc -l)
    if [ "${tables}" -gt 0 ]; then
        log "database already contains SNEP data; skipping import"
        return 0
    fi

    log "importing SNEP database (first run) ..."
    $MYSQL "${DB_NAME}" < "${WEBROOT}/install/database/schema.sql"
    $MYSQL "${DB_NAME}" < "${WEBROOT}/install/database/system_data.sql"
    $MYSQL "${DB_NAME}" < "${WEBROOT}/install/database/core-cnl.sql"
    $MYSQL "${DB_NAME}" < "${WEBROOT}/modules/portability/install/routes.sql"
    $MYSQL "${DB_NAME}" < "${WEBROOT}/modules/loguser/install/schema.sql"
    $MYSQL "${DB_NAME}" < "${WEBROOT}/modules/billing/install/schema.sql"

    # Recovery environment has no access to the ITC registration service
    # (api.opens.com.br). Mark as "no register" so the UI can be used offline.
    $MYSQL "${DB_NAME}" -e "UPDATE itc_register SET noregister = 1"
    log "database import finished"
}

deploy_asterisk_config() {
    if [ -f /etc/asterisk/.snep-deployed ]; then
        log "asterisk config already deployed; keeping runtime files"
        return 0
    fi

    log "deploying Asterisk configuration from SNEP templates ..."
    mkdir -p /etc/asterisk/snep /var/log/snep /var/lib/asterisk/agi-bin \
             /var/spool/asterisk /var/run/asterisk /var/log/asterisk

    cp -a "${WEBROOT}/install/etc/asterisk/." /etc/asterisk/

    # The templates come from a 64-bit RedHat-like build (astmoddir /usr/lib64).
    # Asterisk 24 installs modules under /usr/lib/asterisk/modules (or lib64).
    if [ -d /usr/lib/asterisk/modules ]; then
        sed -i 's#^astmoddir => .*#astmoddir => /usr/lib/asterisk/modules#' /etc/asterisk/asterisk.conf
    elif [ -d /usr/lib64/asterisk/modules ]; then
        sed -i 's#^astmoddir => .*#astmoddir => /usr/lib64/asterisk/modules#' /etc/asterisk/asterisk.conf
    fi

    # Keep AMI/HTTP inside the container (security rule: AMI on a private network).
    sed -i 's/^bindaddr *= *\[::\]/bindaddr = 127.0.0.1/' /etc/asterisk/manager.conf
    sed -i 's/^bindaddr=.*/bindaddr=127.0.0.1/' /etc/asterisk/http.conf
    sed -i 's/^enabled=yes/enabled=no/' /etc/asterisk/http.conf

    # Asterisk 21+ removed chan_sip/app_macro; force the modern PJSIP driver.
    if [ "${SNEP_SIP_DRIVER:-sip}" = "pjsip" ]; then
        sed -i 's/^sip_driver *= *.*/sip_driver = "pjsip"/' "${SNEP_SETUP}" 2>/dev/null || true
    fi

    # RTP range must match the ports published by docker-compose.
    sed -i 's/^rtpend=.*/rtpend=10200/' /etc/asterisk/rtp.conf

    # AGI and recording directories follow the original server layout.
    ln -sfn "${WEBROOT}/agi" /var/lib/asterisk/agi-bin/snep
    ln -sfn "${WEBROOT}/arquivos" /var/spool/asterisk/monitor
    ln -sfn /var/log/asterisk/full /var/log/snep/full

    touch /etc/asterisk/.snep-deployed
    log "asterisk configuration deployed"
}

# Runtime links live outside the persistent volume and must be recreated on
# every container start.
ensure_runtime_links() {
    log "creating runtime links ..."
    rm -f /var/lib/asterisk/agi-bin/snep
    ln -s "${WEBROOT}/agi" /var/lib/asterisk/agi-bin/snep
    rm -rf /var/spool/asterisk/monitor
    ln -s "${WEBROOT}/arquivos" /var/spool/asterisk/monitor
    rm -f /var/log/snep/full
    ln -s /var/log/asterisk/full /var/log/snep/full

    # The recordings bind mount hides the application files of arquivos/.
    # Keep them in sync with the image version.
    for f in index.php load.php; do
        cp -f "/opt/snep-arquivos/$f" "${WEBROOT}/arquivos/$f"
    done
}

# ODBC configuration lives outside the persistent volume, so it must be
# (re)written on every container start.
configure_odbc() {
    log "writing ODBC configuration ..."
    cat > /etc/odbc.ini <<EOF
[MySQL-snep]
Description     = MySQL ODBC Driver
Driver          = MySQL
Server          = ${DB_HOST}
Port            = ${DB_PORT}
User            = ${DB_USER}
Password        = ${DB_PASS}
Database        = ${DB_NAME}
Option          = 3
EOF

    local odbc_driver
    odbc_driver=$(find /usr/lib -name 'libmaodbc.so' -o -name 'libmyodbc.so' 2>/dev/null | head -1)
    cat > /etc/odbcinst.ini <<EOF
[MySQL]
Description     = MySQL ODBC MyODBC Driver
Driver          = ${odbc_driver}
FileUsage       = 1
EOF
}

fix_permissions() {
    log "adjusting permissions ..."
    mkdir -p "${WEBROOT}/arquivos" /var/log/snep
    chown -R www-data:www-data /etc/asterisk/snep /var/log/snep "${WEBROOT}/arquivos"
    chmod -R 775 /etc/asterisk/snep /var/log/snep "${WEBROOT}/arquivos"
    chown www-data:www-data "${SNEP_SETUP}"
    chmod 640 "${SNEP_SETUP}"
    chmod -R 755 "${WEBROOT}/agi"
    # TLS (painel HTTPS + WSS do webphone): auto-assinado gerado uma vez no
    # bind-mount /etc/asterisk/certs (persiste entre recreates), com SANs
    # para localhost e todos os IPs da maquina (LAN/tailnet/docker).
    if [ ! -s /etc/asterisk/certs/matupbx.crt ]; then
        mkdir -p /etc/asterisk/certs
        SAN="DNS:localhost,DNS:$(hostname),IP:127.0.0.1,IP:::1"
        for ip in $(hostname -I 2>/dev/null); do SAN="${SAN},IP:${ip}"; done
        if openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
            -keyout /etc/asterisk/certs/matupbx.key \
            -out /etc/asterisk/certs/matupbx.crt \
            -subj "/CN=MatuPBX" -addext "subjectAltName=${SAN}" >/dev/null 2>&1; then
            chmod 640 /etc/asterisk/certs/matupbx.key
            chmod 644 /etc/asterisk/certs/matupbx.crt
            log "TLS certificate generated (SANs: ${SAN})"
        else
            log "WARN: TLS certificate generation failed"
        fi
    fi
    # HTTPS na 443 padrao p/ LAN/localhost (a 443 dos IPs tailnet e do tailscaled):
    # Listen especifico por IP da LAN (sem CGNAT 100.x nem bridges docker 172.x).
    for ip in $(hostname -I 2>/dev/null); do
        case "$ip" in *.*.*.*) ;; *) continue;; esac
        case "$ip" in 100.*|172.17.*|172.18.*) continue;; esac
        grep -qx "Listen ${ip}:443" /etc/apache2/ports.conf 2>/dev/null || echo "Listen ${ip}:443" >> /etc/apache2/ports.conf
    done
    grep -qx "Listen 127.0.0.1:443" /etc/apache2/ports.conf 2>/dev/null || echo "Listen 127.0.0.1:443" >> /etc/apache2/ports.conf
    grep -qx "Listen \[::1\]:443" /etc/apache2/ports.conf 2>/dev/null || echo "Listen [::1]:443" >> /etc/apache2/ports.conf
    # Spool de voicemail: o painel web (www-data) le/apaga/marca mensagens
    # deixadas pelo Asterisk (root). Grupo www-data + setgid em todas as
    # pastas; dirmode=2775/filemode=0664 (voicemail.conf) mantem as novas.
    mkdir -p /var/spool/asterisk/voicemail/default
    chgrp -R www-data /var/spool/asterisk/voicemail
    chmod -R g+rwX /var/spool/asterisk/voicemail
    chmod 2775 /var/spool/asterisk/voicemail/default
    find /var/spool/asterisk/voicemail -type d -exec chmod g+s {} +
}

# setup.conf lives outside the web root. The AMI secret is generated once and
# kept with the Asterisk configuration; the database settings come from the
# compose environment.
configure_setup() {
    log "configuring setup.conf and AMI credentials ..."
    mkdir -p /etc/snep

    # Never keep the configuration file inside the web root.
    rm -f "${WEBROOT}/includes/setup.conf"

    local secret_file=/etc/asterisk/.ami-secret
    if [ ! -s "${secret_file}" ]; then
        openssl rand -hex 16 > "${secret_file}"
        chmod 640 "${secret_file}"
    fi
    local ami_secret
    ami_secret=$(cat "${secret_file}")
    sed -i "s/^secret *= *.*/secret = ${ami_secret}/" /etc/asterisk/manager.conf
    sed -i "s/^pass_sock *= *.*/pass_sock = \"${ami_secret}\"/" "${SNEP_SETUP}"

    sed -i "s/^db.host *= *.*/db.host = \"${DB_HOST}\"/" "${SNEP_SETUP}"
    sed -i "s/^db.username *= *.*/db.username = \"${DB_USER}\"/" "${SNEP_SETUP}"
    sed -i "s/^db.password *= *.*/db.password = \"${DB_PASS}\"/" "${SNEP_SETUP}"
    sed -i "s/^db.dbname *= *.*/db.dbname = \"${DB_NAME}\"/" "${SNEP_SETUP}"

    # SIP driver selection (sip = chan_sip legacy, pjsip = Asterisk 21+)
    if [ "${SNEP_SIP_DRIVER:-sip}" = "pjsip" ]; then
        sed -i 's/^sip_driver *= *.*/sip_driver = "pjsip"/' "${SNEP_SETUP}"
        touch /etc/asterisk/pjsip.conf /etc/asterisk/snep/snep-pjsip.conf
        grep -q "snep/snep-pjsip.conf" /etc/asterisk/pjsip.conf \
            || echo "#include snep/snep-pjsip.conf" >> /etc/asterisk/pjsip.conf
        chown www-data:www-data /etc/asterisk/pjsip.conf /etc/asterisk/snep/snep-pjsip.conf
    fi
}

wait_for_db
install_database
deploy_asterisk_config
ensure_runtime_links
configure_odbc
configure_setup
fix_permissions

# DNS local rapido: nomes internos instantaneos (evita timeouts de ~8s
# por consulta que atrasavam o setup de chamadas em ~13s)
grep -q "docker-MatuPBX" /etc/hosts || echo "127.0.0.1 docker-MatuPBX MatuPBX matupbx" >> /etc/hosts
if [ -n "${MATUPBX_TAILNET_HOST:-}" ] && [ -n "${MATUPBX_LAN_IP:-}" ]; then grep -q "$MATUPBX_TAILNET_HOST" /etc/hosts || echo "$MATUPBX_LAN_IP $MATUPBX_TAILNET_HOST" >> /etc/hosts; fi
printf "nameserver ${MATUPBX_DNS1:-1.1.1.1}
nameserver ${MATUPBX_DNS2:-8.8.8.8}
options timeout:2 attempts:2
" > /etc/resolv.conf

log "starting services"
exec "$@"
