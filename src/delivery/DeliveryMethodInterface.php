<?php

declare(strict_types=1);

namespace Dancecolor\Start\delivery;

/**
 * Способ доставки заказа.
 *
 * Каждый способ доставки умеет рассчитывать свою стоимость в зависимости
 * от суммы заказа. Цены указываются в целых рублях.
 */
interface DeliveryMethodInterface
{
    /**
     * Возвращает стоимость доставки для заказа с указанной суммой.
     *
     * @param int $orderTotal Сумма заказа в целых рублях
     *
     * @return int Стоимость доставки в целых рублях
     */
    public function getCost(int $orderTotal): int;
}
