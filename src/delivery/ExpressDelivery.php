<?php

declare(strict_types=1);

namespace Dancecolor\Start\delivery;

/**
 * Экспресс-доставка.
 *
 * Экспресс-доставка всегда имеет фиксированную стоимость и не зависит
 * от суммы заказа.
 */
final class ExpressDelivery implements DeliveryMethodInterface
{
    private int $cost = 2500;

    /**
     * {@inheritDoc}
     */
    public function getCost(int $orderTotal): int
    {
        return $this->cost;
    }
}
