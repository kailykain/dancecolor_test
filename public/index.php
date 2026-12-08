<?php

declare(strict_types=1);

use Dancecolor\Start\cart\Cart;
use Dancecolor\Start\delivery\DeliveryType;
use Dancecolor\Start\services\CalculateCart;

require __DIR__ . '/../vendor/autoload.php';

/**
 * Точка входа API расчёта корзины.
 *
 * Принимает POST-запрос с параметрами корзины:
 *   {
 *       "id": 1,
 *       "name": "Минимальная корзина",
 *       "items": { "3": 1 },
 *       "promoCode": null,
 *       "deliveryType": "Pickup"
 *   }
 *
 * Собирает из них объект Cart, передаёт его в CalculateCart и возвращает
 * результат расчёта в формате JSON.
 */

header('Content-Type: application/json; charset=utf-8');

/**
 * Отправляет JSON-ответ с указанным HTTP-статусом и завершает работу скрипта.
 *
 * @param array<string, mixed> $data
 */
$respond = static function (array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
};

// Принимаем только POST-запросы.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $respond(['error' => 'Метод не поддерживается. Используйте POST.'], 405);
}

// Читаем тело запроса. Поддерживаем JSON и обычные form-data запросы.
$rawBody = file_get_contents('php://input') ?: '';
$payload = null;

if (trim($rawBody) !== '') {
    try {
        $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $respond(['error' => 'Некорректный JSON: ' . $e->getMessage()], 400);
    }
}

if (!is_array($payload)) {
    // Фолбэк на form-data (application/x-www-form-urlencoded / multipart).
    $payload = $_POST;
}

if (!is_array($payload) || $payload === []) {
    $respond(['error' => 'Пустое тело запроса.'], 400);
}

// Формируем корзину из параметров запроса.
$items = $payload['items'] ?? [];

if (!is_array($items)) {
    $respond(['error' => 'Параметр "items" должен быть объектом вида {"id": количество}.'], 400);
}

$promoCode = isset($payload['promoCode']) && $payload['promoCode'] !== ''
    ? (string) $payload['promoCode']
    : null;

try {
    $deliveryType = isset($payload['deliveryType']) && $payload['deliveryType'] !== ''
        ? DeliveryType::fromName((string) $payload['deliveryType'])
        : null;
} catch (ValueError $e) {
    $respond(['error' => $e->getMessage()], 400);
}

$isAuthorized = (bool) ($payload['isAuthorized'] ?? false);

$cart = new Cart(
    items: $items,
    promoCode: $promoCode,
    deliveryType: $deliveryType,
);

// Передаём корзину на просчёт и возвращаем результат.
try {
    $calculator = new CalculateCart($cart, $isAuthorized);
    $result = $calculator->calculate();
} catch (Throwable $e) {
    $respond(['error' => $e->getMessage()], 400);
}

$respond($result);
