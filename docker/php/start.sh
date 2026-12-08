#!/bin/sh
set -e

# Запускаем PHP-FPM в фоне
php-fpm -D

# Запускаем nginx в foreground, чтобы контейнер не завершился
exec nginx -g 'daemon off;'
