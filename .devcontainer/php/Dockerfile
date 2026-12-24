# PHP and Composer for the checks and the package build, run through bin/php and bin/composer.
# https://hub.docker.com/_/php
# Since 8.6 the plain tags are thread-safe builds and mbstring is not built in
FROM php:8.6-nts

# zip and rsync are for the package build, git and unzip for Composer, and the other extensions are what
# openmage/magento-lts, a development package for PHPStan, requires
# hadolint ignore=DL3008
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends git rsync unzip \
      libicu-dev libonig-dev libpng-dev libssl-dev libxml2-dev libzip-dev; \
    docker-php-ext-install -j"$(nproc)" ftp gd intl mbstring pdo_mysql soap zip; \
    rm -rf /var/lib/apt/lists/*; \
    echo 'memory_limit = -1' > "$PHP_INI_DIR/conf.d/memory-limit.ini"

# https://hub.docker.com/_/composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
