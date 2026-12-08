<?php

declare(strict_types=1);

namespace Dancecolor\Start\Tests\Services;

use Dancecolor\Start\cart\Cart;
use Dancecolor\Start\delivery\DeliveryType;
use Dancecolor\Start\models\Product;
use Dancecolor\Start\models\PromoCode;
use Dancecolor\Start\models\Promotion;
use Dancecolor\Start\services\CalculateCart;
use Dancecolor\Start\services\Loader;
use Dancecolor\Start\services\PromotionFinder;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Тесты поиска акций, действующих на товар, в сервисе CalculateCart.
 */
final class CalculateCartTest extends TestCase
{
    private const FIXTURES_DIR = __DIR__ . '/../fixtures';

    /**
     * Создаёт сервис расчёта на фикстурном каталоге данных.
     */
    private function createService(): CalculateCart
    {
        return new CalculateCart(new Cart(), false, new Loader(self::FIXTURES_DIR));
    }

    /**
     * Создаёт поисковик акций на фикстурном каталоге данных.
     */
    private function createPromotionFinder(): PromotionFinder
    {
        $loader = new Loader(self::FIXTURES_DIR);

        return new PromotionFinder(
            $loader->loadProducts(),
            $loader->loadCategories(),
            $loader->loadPromotions(),
        );
    }

    /**
     * Фиксированный момент времени, попадающий в диапазоны действующих акций.
     */
    private function moment(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-15T12:00:00+03:00');
    }

    /**
     * Вызывает приватный метод сервиса через рефлексию.
     */
    private function invokePrivate(object $service, string $method, mixed ...$args): mixed
    {
        return (new ReflectionMethod($service, $method))->invoke($service, ...$args);
    }

    /**
     * Извлекает идентификаторы акций из списка.
     *
     * @param Promotion[] $promotions
     *
     * @return int[]
     */
    private static function promotionIds(array $promotions): array
    {
        return array_map(static fn (Promotion $promotion): int => $promotion->id, $promotions);
    }

    // --- Этап 4: разрешение категорий товара ---

    public function testResolveProductCategoryIdsIncludesAncestors(): void
    {
        $finder = $this->createPromotionFinder();
        $product = new Product(id: 100, name: 'x', price: 1000, legalEntityId: 1, categoryIds: [11]);

        $ids = $this->invokePrivate($finder, 'resolveProductCategoryIds', $product);
        sort($ids);

        self::assertSame([10, 11], $ids);
    }

    public function testResolveProductCategoryIdsKeepsUnknownCategory(): void
    {
        $finder = $this->createPromotionFinder();
        $product = new Product(id: 103, name: 'x', price: 1000, legalEntityId: 1, categoryIds: [999]);

        $ids = $this->invokePrivate($finder, 'resolveProductCategoryIds', $product);

        self::assertSame([999], $ids);
    }

    public function testFilterActiveCategoryIdsExcludesHiddenAndUnknown(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = $this->invokePrivate($finder, 'filterActiveCategoryIds', [10, 11, 12, 13, 999]);
        sort($ids);

        self::assertSame([10, 11, 13], $ids);
    }

    // --- Этап 6: поиск акций для товара ---

    public function testFindPromotionsForProductAppliesAncestorPromotion(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = self::promotionIds($finder->findPromotionsForProduct(100, $this->moment()));

        self::assertSame([205, 200], $ids);
    }

    public function testFindPromotionsForProductSkipsInactivePromotion(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = self::promotionIds($finder->findPromotionsForProduct(100, $this->moment()));

        self::assertNotContains(203, $ids);
    }

    public function testFindPromotionsForProductSkipsExpiredPromotion(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = self::promotionIds($finder->findPromotionsForProduct(100, $this->moment()));

        self::assertNotContains(204, $ids);
    }

    public function testFindPromotionsForProductSkipsHiddenCategoryPromotion(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = self::promotionIds($finder->findPromotionsForProduct(101, $this->moment()));

        self::assertSame([200], $ids);
        self::assertNotContains(201, $ids);
    }

    public function testFindPromotionsForProductSortsByPriorityDesc(): void
    {
        $finder = $this->createPromotionFinder();

        $ids = self::promotionIds($finder->findPromotionsForProduct(104, $this->moment()));

        self::assertSame([205, 202, 200], $ids);
    }

    public function testFindPromotionsForProductReturnsEmptyWhenNoActiveCategories(): void
    {
        $finder = $this->createPromotionFinder();

        self::assertSame([], $finder->findPromotionsForProduct(103, $this->moment()));
    }

    public function testFindPromotionsForProductReturnsEmptyForUnknownProduct(): void
    {
        $finder = $this->createPromotionFinder();

        self::assertSame([], $finder->findPromotionsForProduct(9999, $this->moment()));
    }

    // --- Этап 8: выбор одной акции по приоритету ---

    public function testSelectPromotionForProductReturnsHighestPriority(): void
    {
        $finder = $this->createPromotionFinder();

        $promotion = $finder->selectPromotionForProduct(104, $this->moment());

        self::assertInstanceOf(Promotion::class, $promotion);
        self::assertSame(205, $promotion->id);
    }

    public function testSelectPromotionForProductReturnsNullWhenNoPromotions(): void
    {
        $finder = $this->createPromotionFinder();

        self::assertNull($finder->selectPromotionForProduct(103, $this->moment()));
    }

    public function testSelectPromotionForProductReturnsNullForUnknownProduct(): void
    {
        $finder = $this->createPromotionFinder();

        self::assertNull($finder->selectPromotionForProduct(9999, $this->moment()));
    }

    // --- Проверка промокода ---

    public function testIsPromoCodeAvailableReturnsTrueForActiveCode(): void
    {
        $service = $this->createService();

        self::assertTrue($service->isPromoCodeAvailable('ACTIVE10', $this->moment()));
    }

    public function testIsPromoCodeAvailableIsCaseInsensitive(): void
    {
        $service = $this->createService();

        self::assertTrue($service->isPromoCodeAvailable('active10', $this->moment()));
    }

    public function testIsPromoCodeAvailableReturnsFalseForExpiredCode(): void
    {
        $service = $this->createService();

        self::assertFalse($service->isPromoCodeAvailable('EXPIRED', $this->moment()));
    }

    public function testIsPromoCodeAvailableReturnsFalseForUnknownCode(): void
    {
        $service = $this->createService();

        self::assertFalse($service->isPromoCodeAvailable('UNKNOWN', $this->moment()));
    }

    public function testIsPromoCodeAvailableReturnsFalseForEmptyCode(): void
    {
        $service = $this->createService();

        self::assertFalse($service->isPromoCodeAvailable('   ', $this->moment()));
    }

    public function testFindActivePromoCodeReturnsMatchingPromoCode(): void
    {
        $service = $this->createService();

        $promoCode = $service->findActivePromoCode('BIGORDER', $this->moment());

        self::assertInstanceOf(PromoCode::class, $promoCode);
        self::assertSame(302, $promoCode->id);
    }

    public function testFindActivePromoCodeReturnsNullForExpiredCode(): void
    {
        $service = $this->createService();

        self::assertNull($service->findActivePromoCode('EXPIRED', $this->moment()));
    }

    // --- Формирование промежуточного массива в calculate() ---

    public function testCalculateBuildsCartProductsWithPromotionAndPromoCode(): void
    {
        $cart = new Cart([100 => 2], 'ACTIVE10', DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment());

        self::assertSame(
            [
                [
                    'productId' => 100,
                    'productName' => 'Product in child category',
                    'legalEntityId' => 1,
                    'price' => 1000,
                    'promotionId' => 205,
                    'promotionDiscount' => 15,
                    'promoCodeDiscount' => 10,
                    'quantity' => 2,
                    'total' => 1500,
                ],
            ],
            $service->getCartProducts(),
        );
    }

    public function testCalculateAppliesAuthorizedUserDiscountWhenNoPromotion(): void
    {
        $cart = new Cart([103 => 1], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, true, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment());

        $row = $service->getCartProducts()[0];

        self::assertNull($row['promotionId']);
        self::assertSame(5, $row['promotionDiscount']);
        self::assertSame(0, $row['promoCodeDiscount']);
        self::assertSame(1, $row['quantity']);
        self::assertSame(1000, $row['price']);
        self::assertSame(950, $row['total']);
    }

    public function testCalculateUsesZeroDiscountForUnauthorizedUserWithoutPromotion(): void
    {
        $cart = new Cart([103 => 1], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment());

        $row = $service->getCartProducts()[0];

        self::assertNull($row['promotionId']);
        self::assertSame(0, $row['promotionDiscount']);
        self::assertSame(1000, $row['price']);
        self::assertSame(1000, $row['total']);
    }

    public function testCalculateIgnoresExpiredPromoCode(): void
    {
        $cart = new Cart([100 => 1], 'EXPIRED', DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment());

        self::assertSame(0, $service->getCartProducts()[0]['promoCodeDiscount']);
    }

    public function testCalculateSkipsUnknownProducts(): void
    {
        $cart = new Cart([9999 => 1], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment());

        self::assertSame([], $service->getCartProducts());
    }

    // --- Подарок ---

    public function testCalculateAddsGiftWithZeroPriceWhenOrderAmountExceedsThreshold(): void
    {
        $cart = new Cart([100 => 4], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment(), 102);

        $rows = $service->getCartProducts();

        self::assertCount(2, $rows);

        $gift = $rows[1];

        self::assertSame(102, $gift['productId']);
        self::assertSame(0, $gift['price']);
        self::assertSame(0, $gift['total']);
        self::assertSame(1, $gift['quantity']);
        self::assertNull($gift['promotionId']);
        self::assertSame(0, $gift['promotionDiscount']);
        self::assertSame(0, $gift['promoCodeDiscount']);
    }

    public function testCalculateDoesNotAddGiftWhenOrderAmountIsNotAboveThreshold(): void
    {
        // Ровно 3000 — порог строго больше, подарок не добавляется.
        $cart = new Cart([100 => 3], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $service->calculate($this->moment(), 102);

        self::assertCount(1, $service->getCartProducts());
    }

    public function testPickGiftProductReturnsProductFromCatalog(): void
    {
        $service = $this->createService();

        self::assertInstanceOf(Product::class, $this->invokePrivate($service, 'pickGiftProduct'));
    }

    // --- Формирование итогового результата ---

    public function testBuildResultReturnsPricesTotalDeliveryAndLegalEntities(): void
    {
        $cart = new Cart([100 => 2], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));
        $service->calculate($this->moment());

        $result = $service->buildResult();

        self::assertSame(
            [
                ['productId' => 100, 'productName' => 'Product in child category', 'total' => 1700],
            ],
            $result['prices'],
        );
        self::assertSame(0, $result['deliveryCost']);
        self::assertSame(
            [
                ['legalEntityId' => 1, 'legalEntityName' => 'Test legal entity', 'total' => 1700],
            ],
            $result['legalEntities'],
        );
        self::assertSame(1700, $result['total']);
    }

    public function testBuildResultIncludesCourierDeliveryCost(): void
    {
        $cart = new Cart([100 => 2], null, DeliveryType::Courier);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));
        $service->calculate($this->moment());

        $result = $service->buildResult();

        self::assertSame(1500, $result['deliveryCost']);
        self::assertSame(3200, $result['total']);
    }

    public function testBuildResultGroupsTotalsByLegalEntity(): void
    {
        $cart = new Cart([100 => 1, 105 => 1], null, DeliveryType::Pickup);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));
        $service->calculate($this->moment());

        $result = $service->buildResult();

        self::assertSame(
            [
                ['legalEntityId' => 1, 'legalEntityName' => 'Test legal entity', 'total' => 850],
                ['legalEntityId' => 2, 'legalEntityName' => 'Second legal entity', 'total' => 850],
            ],
            $result['legalEntities'],
        );
    }

    public function testBuildResultTotalEqualsDeliveryPlusLegalEntityTotals(): void
    {
        $cart = new Cart([100 => 2, 105 => 1], null, DeliveryType::Courier);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));
        $service->calculate($this->moment());

        $result = $service->buildResult();

        $legalEntitiesTotal = array_sum(array_column($result['legalEntities'], 'total'));

        self::assertSame($result['deliveryCost'] + $legalEntitiesTotal, $result['total']);
    }

    public function testCalculateThrowsWhenDeliveryTypeIsNotSet(): void
    {
        $cart = new Cart([100 => 1]);
        $service = new CalculateCart($cart, false, new Loader(self::FIXTURES_DIR));

        $this->expectException(RuntimeException::class);

        $service->calculate($this->moment());
    }
}
