<?php

declare(strict_types=1);

namespace Dancecolor\Start\services;

use Dancecolor\Start\cart\Cart;
use Dancecolor\Start\delivery\DeliveryMethodInterface;
use Dancecolor\Start\models\LegalEntity;
use Dancecolor\Start\models\Product;
use Dancecolor\Start\models\PromoCode;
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
     * Поиск актуальных акций, действующих на товар.
     */
    private readonly PromotionFinder $promotionFinder;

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

        $this->promotionFinder = new PromotionFinder(
            $this->all_data['products'],
            $this->all_data['categories'],
            $this->all_data['promotions'],
        );

        // Базовый список товаров корзины формируется сразу при создании сервиса.
        $this->cart_products = $this->buildCartProducts();
    }

    /**
     * Выполняет расчёт корзины.
     *
     * Последовательно применяет промокод, акции по товарам, добавляет подарок,
     * рассчитывает доставку и строит итоговый результат.
     *
     * @return array<string, mixed> Результат расчёта корзины
     */
    public function calculate(?DateTimeImmutable $moment = null, ?int $giftProductId = null): array
    {
        // Применение промокода (один раз на весь заказ).
        $promoCodeDiscount = $this->applyPromoCode($moment);

        // Перебор корзины и применение акций.
        $this->applyPromotions($moment, $promoCodeDiscount);

        // Сумма товаров до применения скидок.
        $orderAmount = $this->calculateOrderAmount();

        // Добавление подарка.
        $this->addGift($orderAmount, $giftProductId);

        // Расчёт доставки.
        $deliveryCost = $this->calculateDeliveryCost($orderAmount);

        // Построение результата.
        return $this->buildResult($deliveryCost);
    }

    /**
     * Определяет скидку по промокоду корзины.
     *
     * Промокод проверяется один раз на весь заказ. Если промокод не задан,
     * не найден или его срок действия истёк — возвращается 0.
     *
     * @param DateTimeImmutable|null $moment Момент времени для проверки срока действия
     *
     * @return int Скидка по промокоду, %
     */
    private function applyPromoCode(?DateTimeImmutable $moment): int
    {
        $cartPromoCode = $this->cart->getPromoCode();

        if ($cartPromoCode === null) {
            return 0;
        }

        $promoCode = $this->findActivePromoCode($cartPromoCode, $moment);

        return $promoCode?->discountPercent ?? 0;
    }

    /**
     * Формирует базовый список товаров корзины без скидок.
     *
     * На основе позиций корзины создаёт строки $this->cart_products. Неизвестные
     * товары (отсутствующие в каталоге) пропускаются. Скидки проставляются позже
     * в applyPromotions().
     *
     * @return array<int, array<string, mixed>> Базовые строки товаров корзины
     */
    private function buildCartProducts(): array
    {
        $cartProducts = [];

        foreach ($this->cart->getItems() as $productId => $quantity) {
            $product = $this->all_data['products'][$productId] ?? null;

            if (!$product instanceof Product) {
                continue;
            }

            $cartProducts[] = [
                'productId' => $product->id,
                'productName' => $product->name,
                'legalEntityId' => $product->legalEntityId,
                'price' => $product->price,
                'promotionId' => null,
                'promotionDiscount' => 0,
                'promoCodeDiscount' => 0,
                'quantity' => $quantity,
                'total' => $product->price * $quantity,
            ];
        }

        return $cartProducts;
    }

    /**
     * Применяет к товарам корзины акции и промокод.
     *
     * Обновляет строки $this->cart_products: определяет акцию товара, суммирует
     * её скидку со скидкой промокода и пересчитывает итог позиции.
     *
     * @param DateTimeImmutable|null $moment           Момент времени для проверки акций
     * @param int                    $promoCodeDiscount Скидка по промокоду, %
     */
    private function applyPromotions(?DateTimeImmutable $moment, int $promoCodeDiscount): void
    {
        foreach ($this->cart_products as $index => $row) {
            // Определяем акцию для товара и процент скидки по ней.
            $productPromotion = $this->resolveProductPromotion((int) $row['productId'], $moment);
            $promotionId = $productPromotion['promotionId'];
            $promotionDiscount = $productPromotion['promotionDiscount'];

            // Скидка по акции и по промокоду суммируются.
            $totalDiscountPercent = $promotionDiscount + $promoCodeDiscount;
            $total = (int) round($row['price'] * $row['quantity'] * (100 - $totalDiscountPercent) / 100);

            $this->cart_products[$index]['promotionId'] = $promotionId;
            $this->cart_products[$index]['promotionDiscount'] = $promotionDiscount;
            $this->cart_products[$index]['promoCodeDiscount'] = $promoCodeDiscount;
            $this->cart_products[$index]['total'] = $total;
        }
    }

    /**
     * Считает сумму товаров корзины до применения скидок.
     *
     * Неизвестные товары (отсутствующие в каталоге) не учитываются. Сумма нужна
     * для расчёта стоимости доставки и порога добавления подарка.
     *
     * @return int Сумма товаров в корзине до применения скидок
     */
    private function calculateOrderAmount(): int
    {
        $orderAmount = 0;

        foreach ($this->cart->getItems() as $productId => $quantity) {
            $product = $this->all_data['products'][$productId] ?? null;

            if (!$product instanceof Product) {
                continue;
            }

            $orderAmount += $product->price * $quantity;
        }

        return $orderAmount;
    }

    /**
     * Добавляет подарочный товар с нулевой ценой, если сумма заказа выше порога.
     *
     * @param int      $orderAmount   Сумма товаров в корзине до применения скидок
     * @param int|null $giftProductId Идентификатор товара-подарка (для тестов)
     */
    private function addGift(int $orderAmount, ?int $giftProductId): void
    {
        if ($orderAmount <= self::GIFT_ORDER_AMOUNT_THRESHOLD) {
            return;
        }

        $gift = $this->pickGiftProduct($giftProductId);

        if ($gift === null) {
            return;
        }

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

    /**
     * Определяет акцию для товара и процент скидки по ней.
     *
     * Если для товара действует акция — возвращает её идентификатор и процент
     * скидки. Если акции нет, но пользователь авторизован — применяется скидка
     * авторизованного пользователя без привязки к акции (id акции пустой).
     * Иначе скидка отсутствует.
     *
     * @param int                    $productId Идентификатор товара
     * @param DateTimeImmutable|null $moment    Момент времени для проверки действия акции
     *
     * @return array{promotionId: int|null, promotionDiscount: int}
     */
    private function resolveProductPromotion(int $productId, ?DateTimeImmutable $moment): array
    {
        $promotion = $this->promotionFinder->selectPromotionForProduct($productId, $moment);

        if ($promotion !== null) {
            // Действует акция — берём её id и процент скидки.
            return [
                'promotionId' => $promotion->id,
                'promotionDiscount' => $promotion->discountPercent,
            ];
        }

        if ($this->isAuthorized) {
            // Акции нет, но пользователь авторизован — скидка 5%, id акции пустой.
            return [
                'promotionId' => null,
                'promotionDiscount' => self::AUTHORIZED_USER_DISCOUNT_PERCENT,
            ];
        }

        // Акции нет и пользователь не авторизован — скидки нет.
        return [
            'promotionId' => null,
            'promotionDiscount' => 0,
        ];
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
     * @param int|null $deliveryCost Стоимость доставки; если не передана — рассчитывается
     *
     * @return array{
     *     prices: array<int, array{productId: int, productName: string, total: int}>,
     *     total: int,
     *     deliveryCost: int,
     *     legalEntities: array<int, array{legalEntityId: int, legalEntityName: string, total: int}>
     * }
     */
    public function buildResult(?int $deliveryCost = null): array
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

        $deliveryCost ??= $this->calculateDeliveryCost($orderAmountBeforeDiscount);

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
            'total' => $orderAmount + $deliveryCost,
            'deliveryCost' => $deliveryCost,
            'legalEntities' => $legalEntities,
        ];
    }

    /**
     * Возвращает стоимость доставки для указанной суммы заказа.
     *
     * Стоимость зависит от выбранного способа доставки; если способ не задан —
     * выбрасывается исключение.
     *
     * @throws RuntimeException Если способ доставки не задан или некорректен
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

}
