# Dancecolor — сервис расчёта корзины

Backend-сервис интернет-магазина спортивного питания и мерча. Принимает корзину
и возвращает расчёт: скидки по акциям, промокод, подарок, стоимость доставки
и разбивку заказа по юрлицам.

Реализован на «чистом» PHP (в проекте используется PHP 8.5), без фреймворка.
Точка входа API — [`public/index.php`](public/index.php:1).

---

## Возможности

- Расчёт скидок по акциям с учётом:
  - активности акции и диапазонов дат (московское время);
  - связи акции с категориями (many-to-many);
  - действия акции на вложенные категории;
  - правила «скрытая категория — акция не применяется»;
  - выбора **одной** акции с наибольшим приоритетом.
- Скидка 5% зарегистрированному пользователю на товары без действующей акции.
- Промокод: проверка срока действия и суммирование со скидкой по акции.
- Подарок (товар с ценой 0 ₽) при сумме заказа выше порога.
- Способы доставки: самовывоз (0 ₽), курьер (1500 ₽, бесплатно от 5000 ₽),
  экспресс (2500 ₽).
- Разбивка итогов по юрлицам.

---

## Принятые решения (где правила допускали разное)

Задание намеренно оставляло спорные места. Все решения зафиксированы в
[`plan/Вопросы.txt`](plan/Вопросы.txt:1) и реализованы в коде:

1. **Формат дат акций.** Акция может иметь несколько диапазонов дат; единичный
   день — частный случай диапазона (value-object [`DateRange`](src/models/DateRange.php:1)).
   Такой вариант самый широкий и покрывает все остальные.
2. **Несколько акций на одну категорию.** Разрешено несколько акций (удобно
   включать/отключать и настраивать на разные периоды).
3. **Суммирование скидок по акциям.** Не суммируются — применяется **одна** акция
   с наибольшим приоритетом ([`PromotionFinder::selectPromotionForProduct()`](src/services/PromotionFinder.php:94)).
   При этом [`findPromotionsForProduct()`](src/services/PromotionFinder.php:46)
   возвращает все подходящие акции — оставлена «закладка» на применение нескольких.
4. **Скидка 5% зарегистрированным + акция.** Не суммируются: 5% применяются
   только к товарам, на которые не действует акция.
5. **Промокод + акция/скидка пользователя.** Промокод **суммируется** со скидкой
   по акции — иначе зарегистрированные пользователи не смогли бы пользоваться
   промокодами.
6. **Что является подарком.** Заранее заданный товар из каталога; добавляется с
   ценой **0 ₽** ([`CalculateCart::addGift()`](src/services/CalculateCart.php:212)).
7. **Момент расчёта доставки.** Стоимость доставки зависит от суммы заказа
   **до применения скидок**.
8. **Прочее.** Цены — в целых рублях; все даты и сравнения — по московскому
   времени (`Europe/Moscow`).

---

## Что не успела и как бы доделала

- **Фронтенд (страница корзины на Vue/Nuxt).** В задании помечен как
  опциональный, поэтому не реализован. Реализация: небольшое SPA с формой выбора
  товаров и способа доставки, отправкой `POST` на `/` и выводом `prices`, `total`
  и разбивки по `legalEntities`.
- **Проверка автотестов.** Тесты в [`tests/`](tests/services/CalculateCartTest.php:1)
  написаны, выполняются без ошибок но проверить что именно решил тестировать ИИ не успела. Следует проверить что тесты покрывают ключевые моменты - корректность работы endpoint и критичные функции в CaulculateCart.

---

## Затраченное время и использование ИИ

- **Время:** ~5 часов, включая настройку окружения (Docker).
- **ИИ:** практически весь код написан с помощью ИИ (что видно из диалога
  [`plan/Диалог с ИИ.txt`](plan/Диалог с ИИ.txt:1)) — генерация моделей,
  загрузчика, способов доставки, сервиса расчёта, тестов, curl-примеров и README.
- **Что делалось самостоятельно:**
  - проектирование логики расчёта корзины;
  - разбор спорных мест задания и фиксация решений ([`plan/Вопросы.txt`](plan/Вопросы.txt:1));
  - постановка задач и уточняющих вопросов, проверка и корректировка
    сгенерированного кода и результатов расчёта;

---

## Структура проекта

```
public/index.php            # HTTP-точка входа (принимает POST, отдаёт JSON)
src/cart/Cart.php           # Модель корзины
src/models/                 # Доменные модели: Product, Category, Promotion,
                            # PromoCode, LegalEntity, DateRange
src/delivery/               # Способы доставки (Pickup, Courier, Express)
src/services/Loader.php     # Загрузка каталога из JSON-файлов
src/services/CalculateCart.php  # Основной сервис расчёта
src/services/PromotionFinder.php # Поиск акций, действующих на товар
src/data/*.json             # Каталог: товары, категории, акции, промокоды, юрлица
tests/                      # PHPUnit-тесты и фикстуры
docker/php/                 # Docker-образ (PHP-FPM + nginx)
plan/                       # Задание, вопросы и примеры curl
```

---

## Запуск

Сервис работает в контейнере `dance_test` (PHP-FPM + nginx, порт **8008**).

```bash
# Поднять окружение
docker compose up -d

# Проверить, что контейнер запущен
docker ps --filter "name=dance_test"

# Установить зависимости (если каталога vendor нет)
docker exec dance_test composer install
```

После запуска API доступно по адресу:

```
http://localhost:8008/
```

> PHP-команды всегда выполняются внутри контейнера `dance_test`
> (рабочая директория — `/app`).

### Тесты

```bash
docker exec dance_test ./vendor/bin/phpunit
```

---

## Формат запроса

`POST /` с телом в формате JSON (`Content-Type: application/json`).

| Поле           | Тип                       | Обязательно | Описание |
|----------------|---------------------------|-------------|----------|
| `items`        | объект `{"id": количество}` | да        | Товары корзины: id товара → количество |
| `promoCode`    | строка \| null            | нет         | Код промокода |
| `deliveryType` | строка                    | да          | `Pickup`, `Courier` или `Express` |
| `isAuthorized` | boolean                   | нет         | Авторизован ли пользователь (скидка 5%) |

Пример тела:

```json
{
  "items": { "1": 1, "2": 1, "3": 2 },
  "promoCode": "BIGORDER",
  "deliveryType": "Courier",
  "isAuthorized": true
}
```

## Формат ответа

```json
{
  "prices": [
    { "productId": 1, "productName": "Протеин Whey Gold 1000 г", "total": 2375 }
  ],
  "total": 3875,
  "deliveryCost": 1500,
  "legalEntities": [
    { "legalEntityId": 1, "legalEntityName": "ООО «СпортПит»", "total": 2375 }
  ]
}
```

| Поле             | Описание |
|------------------|----------|
| `prices`         | Позиции корзины с итоговой стоимостью (после скидок) |
| `total`          | Итоговая сумма заказа с учётом доставки |
| `deliveryCost`   | Стоимость доставки |
| `legalEntities`  | Суммы, разбитые по юрлицам |

## Коды ошибок

| Код | Причина |
|-----|---------|
| `400` | Некорректный JSON, пустое тело, неверный `items`/`deliveryType`, ошибка расчёта |
| `405` | Метод не `POST` |

---

## Примеры запросов

Полный набор сценариев — в [`plan/curl-examples.md`](plan/curl-examples.md:1).

### Пример 1. Минимальная корзина (самовывоз, бесплатно)

**Linux / macOS (bash):**
```bash
curl -s -X POST http://localhost:8008/ \
  -H "Content-Type: application/json" \
  -d '{"items":{"3":1},"deliveryType":"Pickup"}'
```

**Windows (PowerShell):**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}'
```

**Windows (CMD):**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}"
```

### Пример 2. Промокод + курьер + авторизованный пользователь

**Linux / macOS (bash):**
```bash
curl -s -X POST http://localhost:8008/ \
  -H "Content-Type: application/json" \
  -d '{"items":{"1":1,"2":1,"3":2},"promoCode":"BIGORDER","deliveryType":"Courier","isAuthorized":true}'
```

**Windows (PowerShell):**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"1\":1,\"2\":1,\"3\":2},\"promoCode\":\"BIGORDER\",\"deliveryType\":\"Courier\",\"isAuthorized\":true}'
```

**Windows (CMD):**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"1\":1,\"2\":1,\"3\":2},\"promoCode\":\"BIGORDER\",\"deliveryType\":\"Courier\",\"isAuthorized\":true}"
```

### Пример 3. Экспресс-доставка, товары разных юрлиц

**Linux / macOS (bash):**
```bash
curl -s -X POST http://localhost:8008/ \
  -H "Content-Type: application/json" \
  -d '{"items":{"1":1,"5":1,"9":2},"deliveryType":"Express"}'
```

**Windows (PowerShell):**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"1\":1,\"5\":1,\"9\":2},\"deliveryType\":\"Express\"}'
```

**Windows (CMD):**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"1\":1,\"5\":1,\"9\":2},\"deliveryType\":\"Express\"}"
```

> **Примечание по Windows.** В PowerShell вызывайте именно `curl.exe`
> (команда `curl` — это алиас `Invoke-WebRequest`). В CMD внутренние кавычки
> экранируются обратным слэшем `\"`. Чтобы избежать проблем с экранированием,
> тело запроса можно вынести в файл `body.json` и передать его так:
> `curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" --data-binary "@body.json"`.

---

## Каталог данных

Данные лежат в [`src/data`](src/data/products.json:1) и загружаются
[`Loader`](src/services/Loader.php:25):

- `products.json` — товары (id, название, цена, юрлицо, категории);
- `categories.json` — категории (иерархия через `parentId`, `isActive`);
- `promotions.json` — акции (процент, диапазоны дат, приоритет, категории);
- `promo_codes.json` — промокоды (код, процент, срок действия, мин. сумма);
- `legal_entities.json` — юрлица;
- `carts.json` — примеры наполнения корзин.

Доступные промокоды: `NY2027` (12%, активен), `BIGORDER` (7%, от 5000 ₽),
`AUTUMN2026` (10%, просрочен).
