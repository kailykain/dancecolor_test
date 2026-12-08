# Правила работы с PHP (режим Code)

## Запуск PHP только из контейнера

Все команды PHP выполняются **исключительно внутри контейнера `dance_test`**.

- Никогда не запускать `php`, `composer`, `phpunit`, `artisan` и любые другие PHP-инструменты напрямую на хосте.
- Всегда оборачивать такие команды в `docker exec`, например:
  - `docker exec dance_test php --version`
  - `docker exec dance_test composer install`
  - `docker exec dance_test php ./bin/console`
  - `docker exec dance_test ./vendor/bin/phpunit`
- Если требуется интерактивный TTY, добавлять флаг `-it`:
  - `docker exec -it dance_test php -a`
- Рабочая директория внутри контейнера — `/app` (соответствует корню проекта на хосте).
  При необходимости задавать её явно: `docker exec -w /app dance_test <команда>`.

## Проверка доступности контейнера

- Перед запуском PHP-команд убедиться, что контейнер поднят:
  `docker ps --filter "name=dance_test"`
- Если контейнер не запущен — сначала поднять окружение (`docker compose up -d`), затем выполнять команду.
