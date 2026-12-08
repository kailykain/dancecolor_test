<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

/**
 * Товар каталога.
 *
 * Согласно заданию у товара есть название, цена и юрлицо.
 * Связь товара с категориями — many-to-many, поэтому хранится список id категорий.
 */
final class Product
{
    /**
     * @param int      $id            Идентификатор товара
     * @param string   $name          Название товара
     * @param int      $price         Цена товара в целых рублях
     * @param int      $legalEntityId Идентификатор юрлица
     * @param int[]    $categoryIds   Идентификаторы категорий товара (many-to-many)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $price,
        public readonly int $legalEntityId,
        public readonly array $categoryIds = [],
    ) {
    }
}
