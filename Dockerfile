FROM php:8.6-cli

# pie remplace pecl, absent des images PHP depuis la 8.6
COPY --from=ghcr.io/php/pie:1.6.4-bin /pie /usr/bin/pie

# 6.4.0 : première version de phpredis qui compile avec PHP 8.6
ARG PHPREDIS_VERSION=6.4.0RC3

RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype6-dev libjpeg-dev libpng-dev libwebp-dev libzip-dev libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && apt-get install -y --no-install-recommends libgmp-dev libtool git vim zip unzip \
    && docker-php-ext-install gd gmp mbstring pdo_mysql zip \
    # redis
    && pie install --no-interaction phpredis/phpredis:${PHPREDIS_VERSION} \
    # clean up
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    ;

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Utilisateur non-root avec l'UID/GID de l'hôte : les fichiers créés dans le bind mount lui appartiennent
ARG UID=1000
ARG GID=1000
RUN groupadd -g $GID dev && useradd -m -u $UID -g $GID dev
USER dev

WORKDIR /app
RUN git config --global --add safe.directory /app

CMD [ "sh" ]
