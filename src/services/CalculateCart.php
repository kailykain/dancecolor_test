<?php

declare(strict_types=1);

namespace Dancecolor\Start\services;

use Dancecolor\Start\cart\Cart;
use Dancecolor\Start\delivery\DeliveryMethodInterface;
use Dancecolor\Start\models\Category;
use Dancecolor\Start\models\LegalEntity;
use Dancecolor\Start\models\Product;
use Dancecolor\Start\models\PromoCode;
use Dancecolor\Start\models\Promotion;
use Dancecolor\Start\services\Loader;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Сервис расчёта скидок в корзине.
 *
 * Принимает корзину и признак авторизации пользователя,
 * выполняет расчёт скидок по акциям, промокодам, подарку и доставке.
 */
final class CalculateCart
{

    /**
     * Скидка авторизованного пользователя на товары без действующей акции, %.
     */
    private const AUTHORIZED_USER_DISCOUNT_PERCENT = 5;

    /**
     * Сумма товаров в корзине (до применения скидок), после которой добавляется подарок.
     */
    private const GIFT_ORDER_AMOUNT_THRESHOLD = 3000;

    protected array $cart_products = [];
    protected array $all_data;

    /**
     * @param Cart $cart         Корзина для расчёта
     * @param bool $isAuthorized Авторизован ли пользователь
     */
    public function __construct(
        private readonly Cart $cart,
        private readonly bool $isAuthorized,
        ?Loader $loader = null,
    ) {
        $this->all_data = ($loader ?? new Loader())->loadData();
    }

    /**
     * Выполняет расчёт корзины.
     *
     * @return array<string, mixed> Результат расчёта корзины
     */
    public function calculate(?DateTimeImmutable $moment = null, ?int $giftProductId = null): array
    {
        // Формируем промежуточный массив по товарам корзины.
        $this->cart_products = [];

        // Промокод корзины проверяем один раз на весь заказ.
        $cartPromoCode = $this->cart->getPromoCode();
        $promoCode = $cartPromoCode !== null
            ? $this->findActivePromoCode($cartPromoCode, $moment)
            : null;
        $promoCodeDiscount = $promoCode?->discountPercent ?? 0;

        // Сумма товаров в корзине до применения скидок.
        $orderAmount = 0;

        foreach ($this->cart->getItems() as $productId => $quantity) {
            $product = $this->all_data['products'][$productId] ?? null;

            if (!$product instanceof Product) {
                continue;
            }

            $orderAmount += $product->price * $quantity;

            $promotion = $this->selectPromotionForProduct($productId, $moment);

            if ($promotion !== null) {
                // Действует акция — берём её id и процент скидки.
                $promotionId = $promotion->id;
                $promotionDiscount = $promotion->discountPercent;
            } elseif ($this->isAuthorized) {
                // Акции нет, но пользователь авторизован — скидка 5%, id акции пустой.
                $promotionId = null;
                $promotionDiscount = self::AUTHORIZED_USER_DISCOUNT_PERCENT;
            } else {
                // Акции нет и пользователь не авторизован — скидки нет.
                $promotionId = null;
                $promotionDiscount = 0;
            }

            // Скидка по акции и по промокоду суммируются.
            $totalDiscountPercent = $promotionDiscount + $promoCodeDiscount;
            $total = (int) round($product->price * $quantity * (100 - $totalDiscountPercent) / 100);

            $this->cart_products[] = [
                'productId' => $product->id,
                'productName' => $product->name,
                'legalEntityId' => $product->legalEntityId,
                'price' => $product->price,
                'promotionId' => $promotionId,
                'promotionDiscount' => $promotionDiscount,
                'promoCodeDiscount' => $promoCodeDiscount,
                'quantity' => $quantity,
                'total' => $total,
            ];
        }

        // Если сумма товаров до скидок превышает порог — добавляем подарок с нулевой ценой.
        if ($orderAmount > self::GIFT_ORDER_AMOUNT_THRESHOLD) {
            $gift = $this->pickGiftProduct($giftProductId);

            if ($gift !== null) {
                $this->cart_products[] = [
                    'productId' => $gift->id,
                    'productName' => $gift->name,
                    'legalEntityId' => $gift->legalEntityId,
                    'price' => 0,
                    'promotionId' => null,
                    'promotionDiscount' => 0,
                    'promoCodeDiscount' => 0,
                    'quantity' => 1,
                    'total' => 0,
                ];
            }
        }
        return $this->buildResult();
    }

    /**
     * Выбирает товар-подарок из каталога.
     *
     * Если передан идентификатор — используется он (например, в тестах),
     * иначе подарок выбирается случайным образом среди существующих товаров.
     */
    private function pickGiftProduct(?int $giftProductId = null): ?Product
    {
        $products = array_filter(
            $this->all_data['products'],
            static fn (mixed $product): bool => $product instanceof Product,
        );

        if ($products === []) {
            return null;
        }

        if ($giftProductId !== null && isset($products[$giftProductId])) {
            return $products[$giftProductId];
        }

        return $products[array_rand($products)];
    }

    /**
     * Формирует итоговый результат расчёта на основе промежуточного массива.
     *
     * Использует $this->cart_products, заполненный в calculate(). Общий итог
     * равен сумме стоимости доставки и итогов по всем юрлицам.
     *
     * @return array{
     *     prices: array<int, array{productId: int, productName: string, total: int}>,
     *     total: int,
     *     deliveryCost: int,
     *     legalEntities: array<int, array{legalEntityId: int, legalEntityName: string, total: int}>
     * }
     */
    public function buildResult(): array
    {
        $prices = [];
        $legalEntityTotals = [];
        $orderAmountBeforeDiscount = 0;
        $orderAmount = 0;

        foreach ($this->cart_products as $row) {
            $prices[] = [
                'productId' => $row['productId'],
                'productName' => $row['productName'],
                'total' => $row['total'],
            ];

            $legalEntityId = (int) $row['legalEntityId'];
            $legalEntityTotals[$legalEntityId] = ($legalEntityTotals[$legalEntityId] ?? 0) + $row['total'];

            // Сумма до скидок нужна для расчёта стоимости доставки.
            $orderAmountBeforeDiscount += $row['price'] * $row['quantity'];
            $orderAmount += $row['total'];
        }

        $deliveryCost = $this->calculateDeliveryCost($orderAmountBeforeDiscount);

        $legalEntities = [];
        $legalEntitiesTotal = 0;

        foreach ($legalEntityTotals as $legalEntityId => $legalEntityTotal) {
            $legalEntity = $this->all_data['legals'][$legalEntityId] ?? null;

            $legalEntities[] = [
                'legalEntityId' => $legalEntityId,
                'legalEntityName' => $legalEntity instanceof LegalEntity ? $legalEntity->name : '',
                'total' => $legalEntityTotal,
            ];

            $legalEntitiesTotal += $legalEntityTotal;
        }

        return [
            'prices' => $prices,
            'total' => $orderAmount,
            'deliveryCost' => $deliveryCost,
            'legalEntities' => $legalEntities,
        ];
    }

    /**
     * Возвращает стоимость доставки для указанной суммы заказа.
     *
     * Стоимость зависит от выбранного способа доставки; если способ не задан —
     * доставка бесплатна.
     */
    private function calculateDeliveryCost(int $orderAmountBeforeDiscount): int
    {
        $deliveryType = $this->cart->getDeliveryType();

        if ($deliveryType === null) {
            throw new RuntimeException('Не задан способ доставки.');
        }

        $method = $deliveryType->method();

        if (!$method instanceof DeliveryMethodInterface) {
            throw new RuntimeException(
                sprintf('Некорректный способ доставки: %s', $deliveryType->name),
            );
        }

        return $method->getCost($orderAmountBeforeDiscount);
    }

    /**
     * Возвращает промежуточный список товаров корзины, сформированный в calculate().
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCartProducts(): array
    {
        return $this->cart_products;
    }

    /**
     * Находит акции, действующие для товара с указанным идентификатором.
     *
     * Учитываются активность акции и её диапазоны дат (по московскому времени),
     * связь акции с категориями many-to-many, действие акции на вложенные
     * категории, а также правило «если категория скрыта — её акция не применяется».
     * Возвращённые акции отсортированы по убыванию приоритета: первая акция —
     * акция с наибольшим приоритетом. Возврат всех подходящих акций оставляет
     * возможность применения нескольких акций.
     *
     * @param int                    $productId Идентификатор товара
     * @param DateTimeImmutable|null $moment    Момент времени для проверки действия акции
     *
     * @return Promotion[] Список действующих акций, отсортированный по убыванию приоритета
     */
    public function findPromotionsForProduct(int $productId, ?DateTimeImmutable $moment = null): array
    {
        $product = $this->all_data['products'][$productId] ?? null;

        if (!$product instanceof Product) {
            return [];
        }

        $moment ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));

        $productCategoryIds = $this->resolveProductCategoryIds($product);
        $activeCategoryIds = $this->filterActiveCategoryIds($productCategoryIds);

        $result = [];

        foreach ($this->all_data['promotions'] as $promotion) {
            if (!$promotion instanceof Promotion) {
                continue;
            }

            if (!$promotion->isActiveAt($moment)) {
                continue;
            }

            if (array_intersect($promotion->categoryIds, $activeCategoryIds) === []) {
                continue;
            }

            $result[] = $promotion;
        }

        usort(
            $result,
            static fn (Promotion $a, Promotion $b): int => $b->priority <=> $a->priority,
        );

        return $result;
    }

    /**
     * Выбирает одну акцию с наибольшим приоритетом для указанного товара.
     *
     * Реализует основной сценарий «применять только одну акцию в порядке
     * приоритета». Если акций нет — возвращает null.
     *
     * @param int                    $productId Идентификатор товара
     * @param DateTimeImmutable|null $moment    Момент времени для проверки действия акции
     */
    public function selectPromotionForProduct(int $productId, ?DateTimeImmutable $moment = null): ?Promotion
    {
        $promotions = $this->findPromotionsForProduct($productId, $moment);

        return $promotions[0] ?? null;
    }

    /**
     * Проверяет доступность промокода среди действующих промокодов.
     *
     * Промокод считается доступным, если в каталоге есть промокод с таким кодом
     * и его срок действия покрывает указанный момент (по московскому времени).
     * Сравнение кода регистронезависимое, пробелы по краям отбрасываются.
     *
     * @param string                 $code   Код промокода
     * @param DateTimeImmutable|null $moment Момент времени для проверки срока действия
     *
     * @return bool Доступен ли промокод
     */
    public function isPromoCodeAvailable(string $code, ?DateTimeImmutable $moment = null): bool
    {
        return $this->findActivePromoCode($code, $moment) !== null;
    }

    /**
     * Находит действующий промокод по его коду.
     *
     * Возвращает промокод только если его срок действия покрывает указанный
     * момент времени. Если промокод не найден или срок действия истёк
     * (ещё не наступил) — возвращает null.
     *
     * @param string                 $code   Код промокода
     * @param DateTimeImmutable|null $moment Момент времени для проверки срока действия
     */
    public function findActivePromoCode(string $code, ?DateTimeImmutable $moment = null): ?PromoCode
    {
        $normalizedCode = mb_strtoupper(trim($code));

        if ($normalizedCode === '') {
            return null;
        }

        $moment ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));

        foreach ($this->all_data['promoCodes'] as $promoCode) {
            if (!$promoCode instanceof PromoCode) {
                continue;
            }

            if (mb_strtoupper($promoCode->code) !== $normalizedCode) {
                continue;
            }

            if ($promoCode->validity->contains($moment)) {
                return $promoCode;
            }
        }

        return null;
    }

    /**
     * Возвращает идентификаторы категорий товара вместе со всеми родительскими
     * категориями (действие акции распространяется на вложенные категории).
     *
     * @return int[] Уникальные идентификаторы категорий
     */
    private function resolveProductCategoryIds(Product $product): array
    {
        $collected = [];
        $queue = $product->categoryIds;

        while ($queue !== []) {
            $categoryId = (int) array_pop($queue);

            if (isset($collected[$categoryId])) {
                continue;
            }

            $collected[$categoryId] = true;

            $category = $this->all_data['categories'][$categoryId] ?? null;

            if ($category instanceof Category && $category->parentId !== null) {
                $queue[] = $category->parentId;
            }
        }

        return array_keys($collected);
    }

    /**
     * Оставляет только идентификаторы видимых категорий.
     *
     * Скрытые и отсутствующие в каталоге категории отбрасываются.
     *
     * @param int[] $categoryIds Идентификаторы категорий
     *
     * @return int[] Идентификаторы активных категорий
     */
    private function filterActiveCategoryIds(array $categoryIds): array
    {
        $active = [];

        foreach ($categoryIds as $categoryId) {
            $category = $this->all_data['categories'][$categoryId] ?? null;

            if ($category instanceof Category && $category->isActive) {
                $active[] = $categoryId;
            }
        }

        return $active;
    }
}
