# syntax=docker/dockerfile:1

# Базовый образ с PHP 8.5
ARG VERSION

FROM php:${VERSION}-fpm AS php_base

# Установка mlocati для установки расширений PHP
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
# Установка расширений php
RUN install-php-extensions \
    zip \
    intl \
    gd \
    curl \
    opcache
# Установка composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Установка nginx
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

# Копируем базовый конфиг для PHP
COPY ./conf/php.ini /usr/local/etc/php/php.ini
# Копируем конфиг nginx (server-блок на порту 8008, корень /app)
COPY ./conf/nginx.conf /etc/nginx/conf.d/default.conf
# Копируем скрипт запуска php-fpm + nginx
COPY ./start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

# Запускаем nginx + php-fpm
CMD ["/usr/local/bin/start.sh"]

# --- Этап для РАЗРАБОТКИ (dev) ---
FROM php_base AS php_dev
# Установка Xdebug (опционально для дебага)
RUN install-php-extensions xdebug

WORKDIR /app

# --- Этап для Продакшена (dev) ---
FROM php_base AS php_prod

WORKDIR /app