<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Акция.
 *
 * У акции есть название, процент скидки, диапазоны дат действия,
 * активность и приоритет применения.
 * Связь акции с категориями — many-to-many, поэтому хранится список id категорий.
 */
final class Promotion
{
    /**
     * @param int         $id              Идентификатор акции
     * @param string      $name            Название акции
     * @param int         $discountPercent Процент скидки
     * @param DateRange[] $dateRanges      Диапазоны дат действия акции
     * @param bool        $isActive        Активность акции
     * @param int         $priority        Приоритет применения (чем больше — тем важнее)
     * @param int[]       $categoryIds     Идентификаторы категорий действия акции (many-to-many)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $discountPercent,
        public readonly array $dateRanges = [],
        public readonly bool $isActive = true,
        public readonly int $priority = 0,
        public readonly array $categoryIds = [],
    ) {
    }

    /**
     * Действует ли акция на указанный момент времени.
     */
    public function isActiveAt(\DateTimeImmutable $moment): bool
    {
        if (!$this->isActive) {
            return false;
        }

        foreach ($this->dateRanges as $range) {
            if ($range->contains($moment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Действует ли акция сейчас (по московскому времени).
     */
    public function isActiveNow(): bool
    {
        $moment = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));

        return $this->isActiveAt($moment);
    }
}
