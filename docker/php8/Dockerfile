# SNEP web UI on PHP 8.2 (modernization test service).
# Asterisk/AGI keep running on the PHP 5.6 service until the PBX is upgraded.
FROM php:8.6-apache

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpng-dev libjpeg62-turbo-dev libfreetype6-dev libxml2-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install gd pdo_mysql gettext \
 && a2enmod rewrite \
 && rm -rf /var/lib/apt/lists/*

COPY docker/php8/apache-snep.conf /etc/apache2/sites-available/snep.conf
RUN a2ensite snep && a2dissite 000-default

COPY docker/php8/php-snep.ini /usr/local/etc/php/conf.d/zz-snep.ini

# Upstream 3.07 source with the project's PHP 8 compatibility fixes.
COPY source/snep-3 /var/www/html/snep

# setup.conf outside the web root (same layout as the recovery environment).
RUN mkdir -p /etc/snep /var/log/snep
COPY docker/snep/setup.conf /etc/snep/setup.conf
RUN chown -R www-data:www-data /etc/snep /var/log/snep

EXPOSE 80
