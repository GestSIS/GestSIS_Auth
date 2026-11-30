FROM php:8.5-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype6-dev libjpeg-dev libpng-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && apt-get install -y --no-install-recommends libgmp-dev git vim zip unzip \
    && docker-php-ext-install gd gmp pdo_mysql zip \
    # redis
    && pecl install --onlyreqdeps --force redis \
    && docker-php-ext-enable redis \
    # clean up
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && rm -rf /tmp/pear/

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Utilisateur non-root avec l'UID/GID de l'hôte : les fichiers créés dans le bind mount lui appartiennent
ARG UID=1000
ARG GID=1000
RUN groupadd -g $GID dev && useradd -m -u $UID -g $GID dev
USER dev

WORKDIR /app
RUN git config --global --add safe.directory /app

CMD [ "sh" ]
