# План: поиск акций, действующих на товар, в `CalculateCart`

## Задача

Добавить в сервис [`CalculateCart`](src/services/CalculateCart.php:16) метод, который по идентификатору товара возвращает список акций, действующих на этот товар. Учитываются: активность акции ([`Promotion::$isActive`](src/models/Promotion.php:33)) и её диапазоны дат по московскому времени ([`Promotion::isActiveAt()`](src/models/Promotion.php:42)), связь акции с категориями many-to-many ([`Promotion::$categoryIds`](src/models/Promotion.php:35)), действие акции на вложенные категории и правило «если категория скрыта — её акция не применяется» ([`Category::$isActive`](src/models/Category.php:24)).

Метод возвращает **все** подходящие акции, отсортированные по убыванию приоритета (`Promotion::$priority`). Это оставляет «закладку» на применение нескольких акций, а основной сценарий (применение только одной акции с наибольшим приоритетом) реализуется отдельным методом выбора первого элемента.

## Структура плана

*   Настройка PHPUnit (конфигурация и каталог тестов).
*   Расширение сервиса `CalculateCart` (внедрение `Loader`, разрешение категорий товара, поиск и выбор акций).
*   Тесты для добавленного кода.

## План выполнения

### Этап 1: Настройка PHPUnit
**Что добавить/реализовать:**
*   Конфигурацию PHPUnit с bootstrap через `vendor/autoload.php` и тест-сьютом `tests`.
**Файлы для изменения/создания:**
*   `phpunit.xml.dist` — создать: `<phpunit bootstrap="vendor/autoload.php" colors="true">`, `<testsuite name="unit"><directory>tests</directory></testsuite>`.
*   `tests/` — создать пустой каталог для тестов (наполняется на этапах 5 и 8).
**Документация фреймворка/библиотек:**
*   `vendor/phpunit/phpunit/README.md` — раздел конфигурации (XML-схема `phpunit.xml`).
**Примеры в существующем коде:**
*   `composer.json` — уже содержит `phpunit/phpunit` в `require-dev` и PSR-4 автозагрузку `Dancecolor\Start\` → `src/`.
**Команды проверки:**
*   `docker exec dance_test php ./vendor/bin/phpunit` — запускается без ошибок, тестов 0.

### Этап 2: Внедрение `Loader` в `CalculateCart`
**Что добавить/реализовать:**
*   Добавить в конструктор необязательный параметр `?Loader $loader = null`, чтобы в тестах можно было передавать загрузчик с фикстурным каталогом данных; при `null` создавать `new Loader()` как сейчас. Загрузку данных выполнять через `($loader ?? new Loader())->loadData()`.
**Файлы для изменения/создания:**
*   `src/services/CalculateCart.php` — изменить сигнатуру `__construct`, заменить `new Loader()` на инъекцию.
**Примеры в существующем коде:**
*   `src/services/Loader.php` — конструктор принимает `string $dataDir = __DIR__ . '/../data'`, что позволяет подменять каталог данных в тестах.
**Команды проверки:**
*   `docker exec dance_test php -r "require 'vendor/autoload.php'; new Dancecolor\Start\services\CalculateCart(new Dancecolor\Start\cart\Cart(), false); echo 'ok';"`.

### Этап 3: Разрешение категорий товара с учётом вложенности
**Что добавить/реализовать:**
*   Приватный метод `resolveProductCategoryIds(Product $product): array` — возвращает уникальный список id категорий товара вместе со всеми родительскими категориями (обход цепочки `Category::$parentId` вверх; отсутствующие в каталоге категории игнорируются).
*   Приватный метод `filterActiveCategoryIds(array $categoryIds): array` — возвращает только id видимых категорий (`Category::$isActive === true`); id отсутствующих категорий отбрасываются.
**Файлы для изменения/создания:**
*   `src/services/CalculateCart.php` — добавить методы `resolveProductCategoryIds` и `filterActiveCategoryIds`.
**Примеры в существующем коде:**
*   `src/services/Loader.php` — индексация моделей по id (`indexById`), на которую опираются оба метода.
*   `src/models/Category.php` — иерархия задаётся через `parentId`.
**Команды проверки:**
*   `docker exec dance_test php ./vendor/bin/phpunit` — существующие тесты проходят (на этом этапе новых тестов ещё нет).

### Этап 4: Тесты для разрешения категорий
**Что добавить/реализовать:**
*   Каталог фикстур `tests/fixtures/` с JSON-файлами `products.json`, `categories.json`, `legal_entities.json`, `promo_codes.json`, `promotions.json`, `carts.json` (минимально достаточными). В `categories.json` задать: корневую видимую категорию, её дочернюю категорию, скрытую категорию и дочернюю от скрытой. В `products.json` — товары с разными наборами категорий, включая товар с неизвестной категорией.
*   Тест `tests/services/CalculateCartTest.php` (класс `CalculateCartTest`) с тест-кейсами: (а) товар в дочерней категории получает id родительской категории; (б) скрытая категория не попадает в список активных; (в) неизвестная категория игнорируется.
**Файлы для изменения/создания:**
*   `tests/fixtures/products.json`, `tests/fixtures/categories.json`, `tests/fixtures/legal_entities.json`, `tests/fixtures/promo_codes.json`, `tests/fixtures/promotions.json`, `tests/fixtures/carts.json` — создать.
*   `tests/services/CalculateCartTest.php` — создать, тестировать `resolveProductCategoryIds` и `filterActiveCategoryIds` (через рефлексию или косвенно через публичный метод этапа 6; предпочтительно косвенно — прямая проверка только когда метод публичен).
**Документация фреймворка/библиотек:**
*   `vendor/phpunit/phpunit/README.md` — секция написания тестов (`TestCase`, `assertSame`, data providers).
**Примеры в существующем коде:**
*   `src/data/categories.json` — образец структуры иерархии категорий.
*   `src/data/products.json` — образец структуры товаров.
**Команды проверки:**
*   `docker exec dance_test php ./vendor/bin/phpunit --filter CalculateCartTest`.

### Этап 5: Метод поиска акций для товара
**Что добавить/реализовать:**
*   Публичный метод `findPromotionsForProduct(int $productId, ?DateTimeImmutable $moment = null): array`:
    *   если товар не найден в `$this->all_data['products']` — вернуть `[]`;
    *   `$moment ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'))`;
    *   получить `$productCategoryIds = $this->resolveProductCategoryIds($product)` и `$activeCategoryIds = $this->filterActiveCategoryIds($productCategoryIds)`;
    *   для каждой акции из `$this->all_data['promotions']` оставить её, если `$promotion->isActiveAt($moment)` и пересечение `$promotion->categoryIds` с `$activeCategoryIds` непусто (условие действия на вложенные категории и скрытия категорий);
    *   отсортировать результат по убыванию `$promotion->priority` (`usort`), вернуть список `Promotion[]`.
**Файлы для изменения/создания:**
*   `src/services/CalculateCart.php` — добавить метод `findPromotionsForProduct`.
**Документация фреймворка/библиотек:**
*   `vendor/phpunit/phpunit/README.md` — не требуется; используется стандартная библиотека PHP (`DateTimeImmutable`, `DateTimeZone`, `array_intersect`, `usort`).
**Примеры в существующем коде:**
*   `src/models/Promotion.php` — `isActiveAt()` и `isActiveNow()`.
*   `src/services/Loader.php` — структура `$this->all_data` (`products`, `categories`, `promotions`).
**Команды проверки:**
*   `docker exec dance_test php -r "require 'vendor/autoload.php'; \$c = new Dancecolor\Start\services\CalculateCart(new Dancecolor\Start\cart\Cart(), false); var_dump(count(\$c->findPromotionsForProduct(1)));"`.

### Этап 6: Тесты для поиска акций
**Что добавить/реализовать:**
*   В `tests/services/CalculateCartTest.php` добавить тест-кейсы для `findPromotionsForProduct` на фикстурах (с фиксированным `$moment`, например `2026-12-15T12:00:00+03:00`, чтобы результат не зависел от реального времени):
    *   акция на родительскую категорию действует на товар из дочерней категории;
    *   неактивная акция (`isActive === false`) не попадает;
    *   просроченная/не наступившая акция (по `dateRanges`) не попадает;
    *   акция на скрытую категорию не попадает;
    *   товар с несколькими подходящими акциями возвращает их в порядке убывания приоритета;
    *   несуществующий `productId` возвращает `[]`.
**Файлы для изменения/создания:**
*   `tests/services/CalculateCartTest.php` — добавить методы тестов.
**Документация фреймворка/библиотек:**
*   `vendor/phpunit/phpunit/README.md` — data providers и assertions.
**Примеры в существующем коде:**
*   `tests/fixtures/promotions.json` — фикстурные акции, созданные на этапе 4.
**Команды проверки:**
*   `docker exec dance_test php ./vendor/bin/phpunit --filter CalculateCartTest`.

### Этап 7: Метод выбора одной акции по приоритету
**Что добавить/реализовать:**
*   Публичный метод `selectPromotionForProduct(int $productId, ?DateTimeImmutable $moment = null): ?Promotion` — возвращает первый элемент `findPromotionsForProduct(...)` (акция с наибольшим приоритетом) или `null`, если акций нет. Реализует основной сценарий «применять только одну акцию в порядке приоритета», оставляя возможность перейти на применение нескольких.
**Файлы для изменения/создания:**
*   `src/services/CalculateCart.php` — добавить метод `selectPromotionForProduct`.
**Примеры в существующем коде:**
*   `src/services/CalculateCart.php` — `findPromotionsForProduct` (этап 5), возвращающий отсортированный список.
**Команды проверки:**
*   `docker exec dance_test php -r "require 'vendor/autoload.php'; \$c = new Dancecolor\Start\services\CalculateCart(new Dancecolor\Start\cart\Cart(), false); var_dump(\$c->selectPromotionForProduct(1)?->id);"`.

### Этап 8: Тесты для выбора акции
**Что добавить/реализовать:**
*   В `tests/services/CalculateCartTest.php` добавить тест-кейсы для `selectPromotionForProduct`:
    *   товар с несколькими подходящими акциями возвращает акцию с наибольшим приоритетом;
    *   товар без подходящих акций возвращает `null`;
    *   несуществующий `productId` возвращает `null`.
**Файлы для изменения/создания:**
*   `tests/services/CalculateCartTest.php` — добавить методы тестов.
**Документация фреймворка/библиотек:**
*   `vendor/phpunit/phpunit/README.md` — assertions.
**Примеры в существующем коде:**
*   `tests/services/CalculateCartTest.php` — тесты этапа 6.
**Команды проверки:**
*   `docker exec dance_test php ./vendor/bin/phpunit --filter CalculateCartTest`.
