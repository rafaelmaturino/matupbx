# SNEP 3.06.2 recovery environment
# Base: PHP 5.6 + Apache (Debian 9 "stretch" — the last platform of the official php:5.6 images)
# Includes: Asterisk 13 (compiled), SNEP web UI, AGI, ODBC, sounds
FROM php:5.6-apache

ENV DEBIAN_FRONTEND=noninteractive

# Debian 9 is archived; point apt at archive.debian.org and skip Valid-Until checks.
RUN rm -f /etc/apt/sources.list.d/* \
 && printf '%s\n' \
      'deb http://archive.debian.org/debian stretch main contrib non-free' \
      'deb http://archive.debian.org/debian-security stretch/updates main contrib non-free' \
      > /etc/apt/sources.list \
 && printf '%s\n' \
      'Acquire::Check-Valid-Until "false";' \
      'Acquire::AllowInsecureRepositories "true";' \
      'APT::Get::AllowUnauthenticated "true";' \
      > /etc/apt/apt.conf.d/99archive \
 && apt-get update

# Build/runtime dependencies (Asterisk 13 + PHP extensions + ODBC + tooling)
RUN apt-get install -y --allow-unauthenticated --no-install-recommends \
      ca-certificates wget bzip2 file \
      build-essential pkg-config \
      libncurses5-dev libxml2-dev libsqlite3-dev uuid-dev libjansson-dev \
      libssl-dev libcurl4-openssl-dev libedit-dev libnewt-dev \
      unixodbc unixodbc-dev \
      libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
      sox mariadb-client supervisor \
 && rm -rf /var/lib/apt/lists/*

# PHP extensions required by SNEP (see docs/DEPENDENCIES.md)
RUN docker-php-ext-configure gd --with-freetype-dir=/usr/include/ --with-jpeg-dir=/usr/include/ \
 && docker-php-ext-configure mysql --with-mysql=mysqlnd \
 && docker-php-ext-install gd pdo_mysql mysql gettext pcntl

# MySQL ODBC driver from the SNEP era (libmyodbc 5.1 + libmysqlclient18).
# A modern replacement (MariaDB Connector/ODBC) is planned for the modernization phase.
RUN cd /tmp \
 && wget -q http://archive.debian.org/debian/pool/main/m/mysql-5.5/libmysqlclient18_5.5.60-0+deb8u1_amd64.deb \
 && wget -q http://archive.debian.org/debian/pool/main/m/myodbc/libmyodbc_5.1.10-3_amd64.deb \
 && (dpkg -i libmysqlclient18_*.deb libmyodbc_*.deb || dpkg -i --force-depends libmysqlclient18_*.deb libmyodbc_*.deb) \
 && rm -f *.deb \
 && ldconfig

# Asterisk 13 LTS (last 13.x). PJSIP disabled: SNEP uses chan_sip.
ARG ASTERISK_VERSION=13.38.3
RUN cd /tmp \
 && wget -q https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-${ASTERISK_VERSION}.tar.gz \
 && tar xzf asterisk-${ASTERISK_VERSION}.tar.gz \
 && cd asterisk-${ASTERISK_VERSION} \
 && ./configure \
      --sysconfdir=/etc \
      --localstatedir=/var \
      --without-pjproject \
      --without-pjproject-bundled \
      --with-unixodbc \
      --with-ssl \
      $( [ "${ASTERISK_VERSION%%.*}" = "13" ] || echo "--with-jansson-bundled" ) \
 && make menuselect.makeopts \
 && ( menuselect/menuselect --enable chan_sip --enable app_macro menuselect.makeopts || true ) \
 && make -j"$(nproc)" \
 && make install \
 && cd /tmp \
 && rm -rf asterisk-${ASTERISK_VERSION} asterisk-${ASTERISK_VERSION}.tar.gz \
 && ldconfig

# PHP 8.2 CLI used by the AGI scripts (the web UI keeps PHP 5.6 for now).
ARG PHP82_VERSION=8.2.36
RUN cd /tmp \
 && wget -q https://www.php.net/distributions/php-${PHP82_VERSION}.tar.gz \
 && tar xzf php-${PHP82_VERSION}.tar.gz \
 && cd php-${PHP82_VERSION} \
 && ./configure \
      --prefix=/opt/php82 \
      --with-config-file-path=/opt/php82/etc \
      --disable-cgi \
      --disable-phpdbg \
      --without-pear \
      --disable-mbstring \
      --enable-mysqlnd \
      --with-pdo-mysql=mysqlnd \
      --with-gettext \
      --enable-pcntl \
      --with-openssl \
      --with-zlib \
 && make -j"$(nproc)" \
 && make install \
 && mkdir -p /opt/php82/etc \
 && printf 'date.timezone = America/Sao_Paulo\n' > /opt/php82/etc/php.ini \
 && cd /tmp \
 && rm -rf php-${PHP82_VERSION} php-${PHP82_VERSION}.tar.gz \
 && ldconfig

# Apache: SNEP alias /snep
RUN a2enmod rewrite headers \
 && sed -i 's/^Listen 80$/Listen 8081/' /etc/apache2/ports.conf
COPY docker/snep/apache-snep.conf /etc/apache2/sites-available/snep.conf
RUN a2ensite snep && a2dissite 000-default

# PHP settings required by SNEP/AGI
COPY docker/snep/php-snep.ini /usr/local/etc/php/conf.d/zz-snep.ini

# Asterisk sound prompts shipped with SNEP (en, es, pt_BR)
COPY original/snep-3/install/sounds /tmp/snep-sounds
RUN mkdir -p /var/lib/asterisk/sounds/en /var/lib/asterisk/sounds/es /var/lib/asterisk/sounds/pt_BR \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-en-wav-current.tar.gz -C /var/lib/asterisk/sounds/en \
 && tar xzf /tmp/snep-sounds/asterisk-extra-sounds-en-wav-current.tar.gz -C /var/lib/asterisk/sounds/en \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-es-wav-current.tar.gz -C /var/lib/asterisk/sounds/es \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-pt_BR-wav.tgz -C /var/lib/asterisk/sounds/pt_BR \
 && rm -rf /tmp/snep-sounds

# SNEP application (upstream 3.07 source, work copy in source/)
COPY source/snep-3 /var/www/html/snep

# Keep a copy of the files that live inside arquivos/ (recordings volume
# hides them at runtime; the entrypoint restores them).
RUN mkdir -p /opt/snep-arquivos \
 && cp /var/www/html/snep/arquivos/index.php /var/www/html/snep/arquivos/load.php /opt/snep-arquivos/

# Container-specific configuration (paths/DB/AMI inside the compose network)
# setup.conf lives outside the web root; it is created/updated by the entrypoint.
RUN mkdir -p /etc/snep \
 && rm -f /var/www/html/snep/includes/setup.conf
COPY docker/snep/setup.conf /etc/snep/setup.conf
COPY docker/snep/supervisord.conf /etc/supervisor/conf.d/snep.conf
COPY docker/snep/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

# AGI interpreter: PHP 8.2 (the shebangs use /usr/bin/php-cgi).
# The web UI keeps using mod_php 5.6 through Apache.
RUN printf '#!/bin/sh\nexec /opt/php82/bin/php "$@"\n' > /usr/bin/php-cgi \
 && chmod +x /usr/bin/php-cgi

# Headless SIP test clients for homologation (Phase 5/8)
RUN apt-get update \
 && apt-get install -y --no-install-recommends baresip \
 && rm -rf /var/lib/apt/lists/*
COPY tests/softphones /opt/softphones
RUN chmod +x /opt/softphones/start.sh

EXPOSE 80 5060/udp 5038

ENTRYPOINT ["/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]
