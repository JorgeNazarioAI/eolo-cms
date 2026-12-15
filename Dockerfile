# syntax=docker/dockerfile:1

# ── Dependencias PHP (vendor) ───────────────────────────────────────────
# vendor/ no se versiona: se instala aquí y se copia a la imagen final.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress \
        --optimize-autoloader --ignore-platform-reqs

# ── Imagen final ───────────────────────────────────────────────────────
FROM php:8.3-apache

# ffmpeg es opcional (transcodificación de vídeo):
#   docker compose build --build-arg WITH_FFMPEG=1
ARG WITH_FFMPEG=0

RUN apt-get update && apt-get install -y --no-install-recommends \
        libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev curl \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install pdo_mysql zip gd \
    && if [ "$WITH_FFMPEG" = "1" ]; then \
           apt-get install -y --no-install-recommends ffmpeg; \
       fi \
    && rm -rf /var/lib/apt/lists/*

# sodium suele venir compilado; se habilita solo si no lo está.
RUN php -m | grep -q sodium || docker-php-ext-enable sodium

# .htaccess del CMS (raíz, app/, uploads/, storage/) + cabeceras.
RUN a2enmod rewrite headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Límites equivalentes al .user.ini + ocultar la versión de PHP.
RUN printf "upload_max_filesize=100M\npost_max_size=110M\nmemory_limit=256M\nexpose_php=Off\n" \
    > /usr/local/etc/php/conf.d/eolo.ini

COPY . /var/www/html/
COPY --from=vendor /app/vendor /var/www/html/vendor

WORKDIR /var/www/html
RUN chown -R www-data:www-data /var/www/html
