<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

use DateTimeImmutable;

/**
 * Диапазон дат действия акции.
 *
 * Единичный день — частный случай диапазона, когда начало и конец совпадают.
 * Магазин живёт по московскому времени.
 */
final class DateRange
{
    /**
     * @param DateTimeImmutable $from Начало действия (включительно)
     * @param DateTimeImmutable $to   Конец действия (включительно)
     */
    public function __construct(
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
    ) {
    }

    /**
     * Действует ли диапазон на указанную дату (включительно по границам).
     */
    public function contains(DateTimeImmutable $moment): bool
    {
        return $moment >= $this->from && $moment <= $this->to;
    }
}
