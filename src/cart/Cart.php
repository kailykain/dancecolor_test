<?php

declare(strict_types=1);

namespace Dancecolor\Start\cart;

use Dancecolor\Start\delivery\DeliveryType;

/**
 * Корзина заказа.
 *
 * Хранит список товаров в формате «идентификатор товара → количество»,
 * промокод (строку) и выбранный способ доставки (значение DeliveryType).
 */
final class Cart
{
    /**
     * @var array<int, int> Список товаров: идентификатор товара => количество
     */
    private array $items;

    /**
     * @param array<int, int>   $items        Список товаров: идентификатор товара => количество
     * @param string|null       $promoCode    Промокод
     * @param DeliveryType|null $deliveryType Выбранный способ доставки
     */
    public function __construct(
        array $items = [],
        private ?string $promoCode = null,
        private ?DeliveryType $deliveryType = null,
    ) {
        $this->items = self::normalizeItems($items);
    }

    /**
     * Добавляет товар в корзину. Если товар уже есть — увеличивает количество.
     *
     * @param int $productId Идентификатор товара
     * @param int $quantity  Добавляемое количество (должно быть больше нуля)
     */
    public function addItem(int $productId, int $quantity = 1): void
    {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Количество товара должно быть больше нуля.');
        }

        $this->items[$productId] = ($this->items[$productId] ?? 0) + $quantity;
    }

    /**
     * Устанавливает точное количество товара в корзине.
     * Значение меньше или равное нулю удаляет товар из корзины.
     *
     * @param int $productId Идентификатор товара
     * @param int $quantity  Новое количество товара
     */
    public function setQuantity(int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            $this->removeItem($productId);

            return;
        }

        $this->items[$productId] = $quantity;
    }

    /**
     * Удаляет товар из корзины.
     *
     * @param int $productId Идентификатор товара
     */
    public function removeItem(int $productId): void
    {
        unset($this->items[$productId]);
    }

    /**
     * Очищает корзину от товаров.
     */
    public function clear(): void
    {
        $this->items = [];
    }

    /**
     * Возвращает список товаров в формате «идентификатор товара → количество».
     *
     * @return array<int, int>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Возвращает количество конкретного товара в корзине.
     *
     * @param int $productId Идентификатор товара
     *
     * @return int Количество товара (0, если товара нет в корзине)
     */
    public function getQuantity(int $productId): int
    {
        return $this->items[$productId] ?? 0;
    }

    /**
     * Возвращает суммарное количество единиц товара в корзине.
     */
    public function getTotalQuantity(): int
    {
        return array_sum($this->items);
    }

    /**
     * Пуста ли корзина.
     */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Возвращает промокод.
     */
    public function getPromoCode(): ?string
    {
        return $this->promoCode;
    }

    /**
     * Устанавливает промокод (пустая строка нормализуется в null).
     */
    public function setPromoCode(?string $promoCode): void
    {
        $promoCode = $promoCode !== null ? trim($promoCode) : null;
        $this->promoCode = $promoCode === '' ? null : $promoCode;
    }

    /**
     * Возвращает выбранный способ доставки.
     */
    public function getDeliveryType(): ?DeliveryType
    {
        return $this->deliveryType;
    }

    /**
     * Устанавливает способ доставки.
     */
    public function setDeliveryType(?DeliveryType $deliveryType): void
    {
        $this->deliveryType = $deliveryType;
    }



    /**
     * Нормализует список товаров: приводит идентификаторы и количество к int
     * и отбрасывает позиции с неположительным количеством.
     *
     * @param array<int, int> $items
     *
     * @return array<int, int>
     */
    private static function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $productId => $quantity) {
            $productId = (int) $productId;
            $quantity = (int) $quantity;

            if ($quantity > 0) {
                $normalized[$productId] = $quantity;
            }
        }

        return $normalized;
    }
}
