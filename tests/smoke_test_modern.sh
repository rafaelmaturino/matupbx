#!/usr/bin/env bash
# Smoke test do stack MODERNO (MatuPBX): HTTPS :8443, Asterisk 24/PJSIP,
# MariaDB 13, AMI, hints/parking/voicemail, engine de transcrição, dialplan Gosub.
# Uso: tests/smoke_test_modern.sh [base_https_url]
# Credenciais opcionais: SNEP_ADMIN_USER / SNEP_ADMIN_PASSWORD (testa login se setadas).
# O legado (chan_sip/:8081) continua em tests/smoke_test.sh (perfil legacy do compose).
set -u
BASE="${1:-https://localhost:8443/snep}"
PASS=0; FAIL=0; WARN=0
check() { # nome comando...
  local name="$1"; shift
  if "$@" >/dev/null 2>&1; then echo "PASS  $name"; PASS=$((PASS+1));
  else echo "FAIL  $name"; FAIL=$((FAIL+1)); fi
}
warn() { echo "WARN  $1"; WARN=$((WARN+1)); }
http_code() { curl -sk -o /dev/null -w '%{http_code}' --max-time 6 "$1"; }

echo "== containers =="
check "MatuPBX rodando"   bash -c "docker ps --format '{{.Names}}' | grep -qx docker-MatuPBX"
check "DB healthy"        bash -c "docker inspect -f '{{.State.Health.Status}}' docker-MatuPBX-db | grep -qx healthy"
check "Asterisk rodando"  bash -c "docker exec docker-MatuPBX asterisk -rx 'core show version' | grep -q 'Asterisk 24'"

echo "== web / TLS =="
check "painel HTTPS 200"  bash -c "[ \"\$(curl -sk -o /dev/null -w '%{http_code}' --max-time 6 '${BASE}/')\" = 200 ]"
check "HTTP -> HTTPS 301" bash -c "curl -s -o /dev/null -w '%{http_code}' --max-time 6 http://localhost/snep/ | grep -qx 301"
check "login tem form+CSRF" bash -c "curl -sk '${BASE}/index.php/auth/login' | grep -q 'name=\"user\"' && curl -sk '${BASE}/index.php/auth/login' | grep -q '_csrf'"
if [ -n "${SNEP_ADMIN_PASSWORD:-}" ]; then
  TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
  LOGIN_PAGE=$(curl -sk -c "$TMP/c" "${BASE}/index.php/auth/login")
  TOKEN=$(printf '%s' "$LOGIN_PAGE" | grep -oE 'name="_csrf" value="[a-f0-9]+"' | head -1 | sed 's/.*value="//;s/"//')
  curl -sk -b "$TMP/c" -c "$TMP/c" -L -d "user=${SNEP_ADMIN_USER:-admin}&password=${SNEP_ADMIN_PASSWORD}&_csrf=${TOKEN}" "${BASE}/index.php/auth/login" -o "$TMP/after.html"
  check "login admin" bash -c "! grep -qi 'inválido\\|invalid' '$TMP/after.html'"
else
  warn "login nao testado (setar SNEP_ADMIN_PASSWORD)"
fi

echo "== AMI =="
# manager.conf e 600/root no bind: ler o segredo AMI de dentro do container
AMI_SECRET="$(docker exec docker-MatuPBX sed -n 's/^secret *= *//p' /etc/asterisk/manager.conf | head -1)"
check "AMI ParkedCalls" bash -c "docker exec -i docker-MatuPBX python3 - <<'PY'
import socket, time, sys
s = socket.create_connection(('127.0.0.1', 5038), timeout=4); s.recv(4096)
s.sendall(b'Action: Login\r\nUsername: snep\r\nSecret: ${AMI_SECRET}\r\nEvents: off\r\n\r\n')
time.sleep(0.3)
ok = b'Success' in s.recv(4096)
s.sendall(b'Action: ParkedCalls\r\nActionID: smoke\r\n\r\n')
s.settimeout(3); data = b''
try:
    while b'ParkedCallsComplete' not in data:
        c = s.recv(4096)
        if not c: break
        data += c
except socket.timeout: pass
s.sendall(b'Action: Logoff\r\n\r\n'); s.close()
sys.exit(0 if ok and b'ParkedCallsComplete' in data else 1)
PY"

echo "== PJSIP / telefonia =="
check "ramais registrados (Avail>=2)" bash -c "docker exec docker-MatuPBX asterisk -rx 'pjsip show endpoints' | grep -c 'Avail' | awk '\$1>=2'"
check "tronco Registered" bash -c "docker exec docker-MatuPBX asterisk -rx 'pjsip show registrations' | grep -q Registered"
check "transport-wss ativa" bash -c "docker exec docker-MatuPBX asterisk -rx 'pjsip show transports' | grep -q 'transport-wss.*wss'"
check "hints >=22" bash -c "docker exec docker-MatuPBX asterisk -rx 'core show hints' | grep -oE '[0-9]+ hints registered' | grep -oE '^[0-9]+' | awk '\$1>=22'"
check "parking lot enabled" bash -c "docker exec docker-MatuPBX asterisk -rx 'parking show' | grep -q 'Enabled.*yes'"
check "voicemail users>=1" bash -c "docker exec docker-MatuPBX asterisk -rx 'voicemail show users for default' | grep -c 'mailbox:' | awk '\$1>=1'"
check "ODBC ativo" bash -c "docker exec docker-MatuPBX asterisk -rx 'odbc show' | grep -q 'active connections: 1'"
check "app_macro ausente / Gosub presente" bash -c "docker exec docker-MatuPBX asterisk -rx 'core show application Gosub' | grep -q Gosub && ! docker exec docker-MatuPBX asterisk -rx 'core show application Macro' | grep -q 'Info about'"

echo "== banco =="
check "banco (tabelas/peers/users/transcriptions)" docker exec -i docker-MatuPBX php <<'PHP'
<?php
set_include_path('/var/www/html/snep/lib'); require_once 'Snep/Config.php'; Snep_Config::setConfigFile(Snep_Config::getConfigFile());
require_once 'Zend/Loader/Autoloader.php'; Zend_Loader_Autoloader::getInstance()->registerNamespace(array('Snep_','PBX_','Asterisk_'));
Zend_Registry::set('config', Snep_Config::getConfig());
$db = Snep_Db::getInstance();
$ok = $db->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='snep'") >= 55
  && $db->fetchOne("SELECT COUNT(*) FROM peers WHERE peer_type='R'") >= 1
  && $db->fetchOne("SELECT COUNT(*) FROM users") >= 1
  && $db->fetchOne("SHOW TABLES LIKE 'transcriptions'");
exit($ok ? 0 : 1);
PHP

echo "== engine transcricao / TLS / dialplan =="
check "whisper-cli + modelo" bash -c "docker exec docker-MatuPBX sh -c 'test -x /usr/local/bin/whisper-cli && test -r /usr/share/whisper/ggml-small.bin'"
check "certificado TLS" test -r configs/asterisk-modern/certs/matupbx.crt
check "dialplan vivo sem Macro(" bash -c "! grep -q 'Macro(' configs/asterisk-modern/extensions.conf && grep -q 'Gosub(sub-dialpeer' configs/asterisk-modern/extensions.conf"

echo
echo "RESULT: ${PASS} passed, ${FAIL} failed, ${WARN} warnings"
[ "$FAIL" -eq 0 ]
