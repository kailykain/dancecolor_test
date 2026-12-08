<?php

declare(strict_types=1);

namespace Dancecolor\Start\delivery;

/**
 * Самовывоз.
 *
 * Самовывоз всегда бесплатный, поэтому стоимость не зависит от суммы заказа.
 */
final class PickupDelivery implements DeliveryMethodInterface
{
    /**
     * {@inheritDoc}
     */
    public function getCost(int $orderTotal): int
    {
        return 0;
    }
}
