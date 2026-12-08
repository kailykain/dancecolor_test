<?php

declare(strict_types=1);

namespace Dancecolor\Start\delivery;

/**
 * Способы доставки заказа.
 *
 * Значением каждого варианта является имя класса, реализующего
 * DeliveryMethodInterface. Это позволяет однозначно сопоставить
 * выбранный способ доставки с его реализацией.
 */
enum DeliveryType: string
{
    case Pickup = PickupDelivery::class;
    case Courier = CourierDelivery::class;
    case Express = ExpressDelivery::class;

    /**
     * Возвращает вариант доставки по его имени (например, «Courier»).
     *
     * @throws \ValueError Если вариант с таким именем не существует
     */
    public static function fromName(string $name): self
    {
        foreach (self::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }

        throw new \ValueError(sprintf('Неизвестный способ доставки: %s', $name));
    }

    /**
     * Возвращает экземпляр способа доставки, соответствующий варианту.
     */
    public function method(): DeliveryMethodInterface
    {
        return new ($this->value)();
    }
}
