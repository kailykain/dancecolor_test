<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

/**
 * Юрлицо магазина.
 *
 * Корзина после расчёта разделяется на платежи по юрлицам,
 * поэтому товар ссылается на юрлицо через `Product::$legalEntityId`.
 */
final class LegalEntity
{
    /**
     * @param int    $id   Идентификатор юрлица
     * @param string $name Название юрлица
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
    ) {
    }
}
