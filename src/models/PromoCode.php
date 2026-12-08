<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

use DateTimeImmutable;

/**
 * Промокод.
 *
 * Промокод имеет название, код, процент скидки, срок действия и минимальную сумму заказа.
 * Скидка по промокоду применяется к каждому товару в корзине и суммируется
 * со скидками по акции и скидкой зарегистрированного пользователя.
 */
final class PromoCode
{
    /**
     * @param int       $id             Идентификатор промокода
     * @param string    $name           Название промокода
     * @param string    $code           Код промокода
     * @param int       $discountPercent Процент скидки
     * @param DateRange $validity       Срок действия промокода
     * @param int       $minOrderAmount Минимальная сумма заказа в целых рублях
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $code,
        public readonly int $discountPercent,
        public readonly DateRange $validity,
        public readonly int $minOrderAmount = 0,
    ) {
    }

    /**
     * Доступен ли промокод в указанный момент при заданной сумме заказа.
     */
    public function isApplicableAt(DateTimeImmutable $moment, int $orderAmount): bool
    {
        return $this->validity->contains($moment) && $orderAmount >= $this->minOrderAmount;
    }
}
