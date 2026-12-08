<?php

declare(strict_types=1);

namespace Dancecolor\Start\services;

use Dancecolor\Start\cart\Cart;
use Dancecolor\Start\delivery\DeliveryType;
use Dancecolor\Start\models\Category;
use Dancecolor\Start\models\DateRange;
use Dancecolor\Start\models\LegalEntity;
use Dancecolor\Start\models\Product;
use Dancecolor\Start\models\PromoCode;
use Dancecolor\Start\models\Promotion;
use DateTimeImmutable;
use JsonException;
use RuntimeException;

/**
 * Загрузчик каталога из JSON-файлов.
 *
 * Отвечает за чтение файлов данных и преобразование «сырых» массивов
 * в экземпляры доменных моделей. Каталог берётся из каталога `src/data`.
 */
final class Loader
{
    /**
     * @param string $dataDir Каталог с JSON-файлами каталога
     */
    public function __construct(
        private readonly string $dataDir = __DIR__ . '/../data',
    ) {
    }

    /**
     * Загружает весь каталог целиком.
     *
     * @return array{
     *     products: Product[],
     *     categories: Category[],
     *     legals: LegalEntity[],
     *     promoCodes: PromoCode[],
     *     promotions: Promotion[],
     *     carts: Cart[]
     * }
     */
    public function loadData(): array
    {
        return [
            'products' => $this->loadProducts(),
            'categories' => $this->loadCategories(),
            'legals' => $this->loadLegalEntities(),
            'promoCodes' => $this->loadPromoCodes(),
            'promotions' => $this->loadPromotions(),
            'carts' => $this->loadCarts(),
        ];
    }

    /**
     * Загружает товары из `products.json`.
     *
     * @return Product[]
     */
    public function loadProducts(): array
    {
        return array_map(
            static fn (array $row): Product => new Product(
                id: (int) $row['id'],
                name: (string) $row['name'],
                price: (int) $row['price'],
                legalEntityId: (int) $row['legalEntityId'],
                categoryIds: array_map('intval', $row['categoryIds'] ?? []),
            ),
            $this->readJson('products.json'),
        );
    }

    /**
     * Загружает категории из `categories.json`.
     *
     * @return Category[]
     */
    public function loadCategories(): array
    {
        return array_map(
            static fn (array $row): Category => new Category(
                id: (int) $row['id'],
                name: (string) $row['name'],
                isActive: (bool) ($row['isActive'] ?? true),
                parentId: isset($row['parentId']) ? (int) $row['parentId'] : null,
            ),
            $this->readJson('categories.json'),
        );
    }

    /**
     * Загружает юрлица из `legal_entities.json`.
     *
     * @return LegalEntity[]
     */
    public function loadLegalEntities(): array
    {
        return array_map(
            static fn (array $row): LegalEntity => new LegalEntity(
                id: (int) $row['id'],
                name: (string) $row['name'],
            ),
            $this->readJson('legal_entities.json'),
        );
    }

    /**
     * Загружает промокоды из `promo_codes.json`.
     *
     * @return PromoCode[]
     */
    public function loadPromoCodes(): array
    {
        return array_map(
            static fn (array $row): PromoCode => new PromoCode(
                id: (int) $row['id'],
                name: (string) $row['name'],
                code: (string) $row['code'],
                discountPercent: (int) $row['discountPercent'],
                validity: self::createDateRange($row['validity']),
                minOrderAmount: (int) ($row['minOrderAmount'] ?? 0),
            ),
            $this->readJson('promo_codes.json'),
        );
    }

    /**
     * Загружает акции из `promotions.json`.
     *
     * @return Promotion[]
     */
    public function loadPromotions(): array
    {
        return array_map(
            static fn (array $row): Promotion => new Promotion(
                id: (int) $row['id'],
                name: (string) $row['name'],
                discountPercent: (int) $row['discountPercent'],
                dateRanges: array_map(
                    static fn (array $range): DateRange => self::createDateRange($range),
                    $row['dateRanges'] ?? [],
                ),
                isActive: (bool) ($row['isActive'] ?? true),
                priority: (int) ($row['priority'] ?? 0),
                categoryIds: array_map('intval', $row['categoryIds'] ?? []),
            ),
            $this->readJson('promotions.json'),
        );
    }

    /**
     * Загружает варианты наполнения корзин из `carts.json`.
     *
     * @return Cart[]
     */
    public function loadCarts(): array
    {
        return array_map(
            static fn (array $row): Cart => new Cart(
                items: $row['items'] ?? [],
                promoCode: isset($row['promoCode']) ? (string) $row['promoCode'] : null,
                deliveryType: isset($row['deliveryType'])
                    ? DeliveryType::fromName((string) $row['deliveryType'])
                    : null,
            ),
            $this->readJson('carts.json'),
        );
    }

    /**
     * Читает JSON-файл каталога и возвращает декодированный массив.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws RuntimeException Если файл не найден или содержит некорректный JSON
     */
    private function readJson(string $fileName): array
    {
        $path = rtrim($this->dataDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;

        if (!is_file($path)) {
            throw new RuntimeException(sprintf('Файл данных не найден: %s', $path));
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException(sprintf('Не удалось прочитать файл данных: %s', $path));
        }

        try {
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException(
                sprintf('Некорректный JSON в файле %s: %s', $path, $e->getMessage()),
                0,
                $e,
            );
        }

        if (!is_array($data)) {
            throw new RuntimeException(sprintf('Ожидался массив в файле: %s', $path));
        }

        return $data;
    }

    /**
     * Создаёт диапазон дат из ассоциативного массива с ключами `from` и `to`.
     *
     * @param array{from: string, to: string} $range
     */
    private static function createDateRange(array $range): DateRange
    {
        return new DateRange(
            new DateTimeImmutable($range['from']),
            new DateTimeImmutable($range['to']),
        );
    }
}
