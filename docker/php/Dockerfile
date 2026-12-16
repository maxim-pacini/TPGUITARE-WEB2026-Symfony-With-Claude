# Image PHP 8.5-fpm de développement (aucun Node.js : AssetMapper).
FROM php:8.5-fpm

# Installateur d'extensions PHP (gère les dépendances système)
COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions intl pdo_mysql gd opcache zip

# Alignement de www-data sur l'UID/GID de l'hôte (1000 par défaut) :
# les fichiers générés dans le volume restent modifiables depuis WSL.
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g "${GID}" www-data \
    && mkdir -p /var/www/html /home/www-data/.composer \
    && chown -R www-data:www-data /var/www/html /home/www-data

COPY php.ini /usr/local/etc/php/conf.d/zz-dev.ini

ENV HOME=/home/www-data \
    COMPOSER_HOME=/home/www-data/.composer

WORKDIR /var/www/html
USER www-data

EXPOSE 9000
CMD ["php-fpm"]
