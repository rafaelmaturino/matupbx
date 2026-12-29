# Modern SNEP stack: Ubuntu 24.04 LTS + system PHP + Asterisk 24 (PJSIP)
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive TZ=America/Sao_Paulo

RUN apt-get update && apt-get install -y --no-install-recommends \
      apache2 software-properties-common ca-certificates gnupg \
      mariadb-client supervisor sox ffmpeg cmake git unixodbc unixodbc-dev odbc-mariadb sngrep tcpdump iproute2 sudo \
      wget bzip2 file build-essential pkg-config \
      libncurses-dev libxml2-dev libsqlite3-dev uuid-dev libjansson-dev \
      libssl-dev libsrtp2-dev libopus-dev libcurl4-openssl-dev libedit-dev libnewt-dev \
      libpng-dev libjpeg-dev libfreetype6-dev \
 && add-apt-repository -y ppa:ondrej/php \
 && apt-get update \
 && apt-get install -y --no-install-recommends \
      php8.6 libapache2-mod-php8.6 php8.6-cli php8.6-cgi php8.6-mysql \
      php8.6-gd php8.6-curl php8.6-xml \
 && (apt-get install -y --no-install-recommends php8.6-gettext || true) \
 && rm -rf /var/lib/apt/lists/*

# Ensure /usr/bin/php and /usr/bin/php-cgi point to PHP 8.6 (AGI shebangs).
RUN ln -sf /usr/bin/php8.6 /usr/bin/php \
 && ln -sf /usr/bin/php-cgi8.6 /usr/bin/php-cgi

# sngrep (SIP capture, GPLv3): needs NET_RAW/NET_ADMIN caps
# Asterisk 24 with the bundled pjproject (PJSIP)
ARG ASTERISK_VERSION=24.0.0
RUN cd /tmp \
 && wget -q https://downloads.asterisk.org/pub/telephony/asterisk/releases/asterisk-${ASTERISK_VERSION}.tar.gz \
 && tar xzf asterisk-${ASTERISK_VERSION}.tar.gz \
 && cd asterisk-${ASTERISK_VERSION} \
 && ./configure \
      --sysconfdir=/etc \
      --localstatedir=/var \
      --with-pjproject-bundled \
      --with-unixodbc \
      --with-ssl \
 && make menuselect.makeopts \
 && make -j"$(nproc)" \
 && make install \
 && cd /tmp \
 && rm -rf asterisk-${ASTERISK_VERSION}* \
 && ldconfig

# Transcricao offline (whisper.cpp + modelo ggml-small pt-BR):
# voicemail e gravacoes, sem API externa. Usado por Snep_Transcription_Manager.
RUN cd /tmp \
 && git clone --depth 1 https://github.com/ggml-org/whisper.cpp whisper.cpp \
 && cmake -S whisper.cpp -B whisper.cpp/build -DCMAKE_BUILD_TYPE=Release \
 && cmake --build whisper.cpp/build -j"$(nproc)" --target whisper-cli \
 && find whisper.cpp/build -name 'libwhisper.so*' -o -name 'libggml*.so*' | xargs -I{} cp -a {} /usr/local/lib/ \
 && install -m0755 whisper.cpp/build/bin/whisper-cli /usr/local/bin/whisper-cli \
 && ldconfig \
 && rm -rf /tmp/whisper.cpp \
 && mkdir -p /usr/share/whisper \
 && wget -q -O /usr/share/whisper/ggml-small.bin https://huggingface.co/ggerganov/whisper.cpp/resolve/main/ggml-small.bin

# sngrep capture needs raw-socket cap for the www-data user
RUN setcap cap_net_raw,cap_net_admin+eip /usr/bin/sngrep || true

# Apache + PHP settings
RUN a2enmod rewrite headers ssl \
 && sed -i '/Listen 443/d' /etc/apache2/ports.conf \
 && echo 'Listen 8443' >> /etc/apache2/ports.conf \
 && echo 'register_argc_argv = On' > /etc/php/8.6/mods-available/snep.ini \
 && phpenmod snep \
 && printf 'date.timezone = America/Sao_Paulo\nerror_reporting = E_ALL & ~E_DEPRECATED\n' >> /etc/php/8.6/apache2/php.ini \
 && printf 'date.timezone = America/Sao_Paulo\n' >> /etc/php/8.6/cli/php.ini \
 && ln -sf /usr/share/zoneinfo/America/Sao_Paulo /etc/localtime \
 && echo 'America/Sao_Paulo' > /etc/timezone

COPY docker/snep/apache-snep.conf /etc/apache2/sites-available/snep.conf
RUN a2ensite snep && a2dissite 000-default

# Asterisk sound prompts shipped with SNEP (en, es, pt_BR) - same as legacy image.
# pt_BR is required: the dialplan sets CHANNEL(language)=pt_BR, otherwise every
# prompt (invalid, voicemail, IVR) falls back to English or silence.
COPY original/snep-3/install/sounds /tmp/snep-sounds
RUN mkdir -p /var/lib/asterisk/sounds/en /var/lib/asterisk/sounds/es /var/lib/asterisk/sounds/pt_BR \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-en-wav-current.tar.gz -C /var/lib/asterisk/sounds/en \
 && tar xzf /tmp/snep-sounds/asterisk-extra-sounds-en-wav-current.tar.gz -C /var/lib/asterisk/sounds/en \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-es-wav-current.tar.gz -C /var/lib/asterisk/sounds/es \
 && tar xzf /tmp/snep-sounds/asterisk-core-sounds-pt_BR-wav.tgz -C /var/lib/asterisk/sounds/pt_BR \
 && rm -rf /tmp/snep-sounds

# SNEP application (upstream 3.07 + project fixes)
COPY source/snep-3 /var/www/html/snep

RUN mkdir -p /etc/snep \
 && rm -f /var/www/html/snep/includes/setup.conf
COPY docker/snep/setup.conf /etc/snep/setup.conf
COPY docker/snep/supervisord.conf /etc/supervisor/conf.d/snep.conf
COPY docker/snep/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh
# Keep a copy of the files hidden by the recordings volume
RUN mkdir -p /opt/snep-arquivos \
 && cp /var/www/html/snep/arquivos/index.php /var/www/html/snep/arquivos/load.php /opt/snep-arquivos/

EXPOSE 80 5060/udp 5038

ENTRYPOINT ["/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]

# Tailscale embedded mode: daemon + CLI inside the image so a fresh server
# install gets a tailnet node (container hostname) with no host tailscaled.
RUN cd /tmp \
 && wget -q https://pkgs.tailscale.com/stable/tailscale_latest_amd64.tgz \
 && tar xzf tailscale_latest_amd64.tgz \
 && install -m0755 tailscale_*/tailscale /usr/sbin/tailscale \
 && install -m0755 tailscale_*/tailscaled /usr/sbin/tailscaled \
 && rm -rf /tmp/tailscale_* \
 && mkdir -p /var/lib/tailscale /run/tailscale-matupbx
COPY docker/snep/tailscaled-run.sh /usr/local/bin/tailscaled-run.sh
RUN chmod +x /usr/local/bin/tailscaled-run.sh

# Módulo Tailscale: www-data pode ligar/desligar o nó (sudo restrito ao CLI).
RUN printf '%s\n' "www-data ALL=(root) NOPASSWD: /usr/local/bin/tailscale" "www-data ALL=(root) NOPASSWD: /usr/sbin/tailscale" > /etc/sudoers.d/matupbx-tailscale && chmod 0440 /etc/sudoers.d/matupbx-tailscale
