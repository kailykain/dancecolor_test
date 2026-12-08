<?php

declare(strict_types=1);

namespace Dancecolor\Start\delivery;

/**
 * Доставка курьером.
 *
 * Стоимость доставки зависит от суммы заказа: до достижения порога
 * действует фиксированная стоимость, начиная с порога доставка бесплатна.
 */
final class CourierDelivery implements DeliveryMethodInterface
{

    private int $cost = 1500;
    private int $freeFromTotal = 5000;

    /**
     * {@inheritDoc}
     */
    public function getCost(int $orderTotal): int
    {
        return $orderTotal >= $this->freeFromTotal ? 0 : $this->cost;
    }
}
