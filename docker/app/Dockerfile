# Imagem de desenvolvimento: PHP 8.5 para o Laravel e Node 26 para o Vite.
# O Vite precisa do PHP porque o plugin do Wayfinder roda "php artisan wayfinder:generate".
FROM node:26-bookworm-slim AS node

FROM php:8.5-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpq-dev \
        libzip-dev \
        libicu-dev \
        libpng-dev \
        libldap2-dev \
    && rm -rf /var/lib/apt/lists/*

# Extensões exigidas pelo Laravel com PostgreSQL, pelo PhpSpreadsheet (gd, zip) e pelo
# login no Active Directory (ldap).
RUN docker-php-ext-configure ldap --with-libdir="lib/$(uname -m)-linux-gnu" \
    && docker-php-ext-install pdo_pgsql intl zip gd ldap

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY php.ini /usr/local/etc/php/conf.d/99-cielo.ini

# O código entra por volume e pertence ao usuário do WSL, então o Git precisa confiar na pasta.
RUN git config --system --add safe.directory /var/www/html

WORKDIR /var/www/html
