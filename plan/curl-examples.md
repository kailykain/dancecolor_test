# Примеры curl-запросов для проверки сервиса (Windows)

Сервис расчёта корзины слушает порт **8008** и принимает только **POST** на `/`:

```
http://localhost:8008/
```

Перед проверкой убедитесь, что контейнер запущен:

```powershell
docker compose up -d
docker ps --filter "name=dance_test"
```

> В Windows 10/11 доступен встроенный `curl.exe`. В **PowerShell** обязательно
> вызывайте именно `curl.exe` (иначе сработает алиас `curl` → `Invoke-WebRequest`).
> В **CMD** используйте `curl` и экранируйте внутренние кавычки обратным слэшем `\"`.

---

## 1. Минимальная корзина (самовывоз, бесплатно)

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}"
```

Ожидаемо: товар id=3 (Креатин, 1200 ₽), доставка 0 ₽.

---

## 2. Авторизованный пользователь — скидка 5%

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"9\":2},\"deliveryType\":\"Pickup\",\"isAuthorized\":true}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"9\":2},\"deliveryType\":\"Pickup\",\"isAuthorized\":true}"
```

Ожидаемо: 2 × 500 ₽ = 1000 ₽ минус 5% = 950 ₽.

---

## 3. Доставка курьером до порога бесплатной (платно, 1500 ₽)

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"6\":1},\"deliveryType\":\"Courier\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"6\":1},\"deliveryType\":\"Courier\"}"
```

Ожидаемо: 800 ₽ < 5000 ₽, доставка 1500 ₽.

---

## 4. Курьер — бесплатная доставка от 5000 ₽

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"2\":1,\"4\":1},\"deliveryType\":\"Courier\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"2\":1,\"4\":1},\"deliveryType\":\"Courier\"}"
```

Ожидаемо: 3200 + 1800 = 5000 ₽ ≥ порога, доставка 0 ₽.

---

## 5. Экспресс-доставка (фиксированная, 2500 ₽)

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"12\":1},\"deliveryType\":\"Express\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"12\":1},\"deliveryType\":\"Express\"}"
```

Ожидаемо: доставка 2500 ₽ независимо от суммы.

---

## 6. Промокод NY2027 (12%) + экспресс

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"12\":1,\"11\":2,\"13\":1},\"promoCode\":\"NY2027\",\"deliveryType\":\"Express\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"12\":1,\"11\":2,\"13\":1},\"promoCode\":\"NY2027\",\"deliveryType\":\"Express\"}"
```

Ожидаемо: скидка 12% по промокоду на товары.

---

## 7. Подарок при сумме заказа > 3000 ₽

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"12\":1},\"deliveryType\":\"Pickup\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"12\":1},\"deliveryType\":\"Pickup\"}"
```

Ожидаемо: 3500 ₽ > 3000 ₽, в `prices` появится позиция с ценой 0 ₽.

---

## 8. Разделение по юрлицам (несколько legalEntity)

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"1\":1,\"5\":1,\"9\":2},\"deliveryType\":\"Pickup\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"1\":1,\"5\":1,\"9\":2},\"deliveryType\":\"Pickup\"}"
```

Ожидаемо: в `legalEntities` будет несколько записей (товары разных юрлиц).

---

## 9. Просроченный промокод (скидка не применится)

**PowerShell:**
```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"1\":1},\"promoCode\":\"AUTUMN2026\",\"deliveryType\":\"Pickup\"}'
```

**CMD:**
```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"1\":1},\"promoCode\":\"AUTUMN2026\",\"deliveryType\":\"Pickup\"}"
```

Ожидаемо: срок действия истёк (октябрь 2026), скидка 0%.

---

## 10. Проверка обработки ошибок

### Неверный способ доставки → 400
**PowerShell:**
```powershell
curl.exe -i -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"1\":1},\"deliveryType\":\"Drone\"}'
```

**CMD:**
```cmd
curl -i -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"1\":1},\"deliveryType\":\"Drone\"}"
```

### Некорректный JSON → 400
**PowerShell:**
```powershell
curl.exe -i -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{bad json}'
```

**CMD:**
```cmd
curl -i -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{bad json}"
```

### GET вместо POST → 405
**PowerShell:**
```powershell
curl.exe -i http://localhost:8008/
```

**CMD:**
```cmd
curl -i http://localhost:8008/
```

---

## Универсальный вариант через файл (удобно для длинных тел)

Чтобы избежать проблем с экранированием кавычек в Windows, положите тело
запроса в файл `body.json`:

```json
{
  "items": { "1": 1, "2": 1, "3": 2 },
  "promoCode": "BIGORDER",
  "deliveryType": "Courier",
  "isAuthorized": true
}
```

И отправьте его из любой оболочки:

```powershell
curl.exe -s -X POST http://localhost:8008/ -H "Content-Type: application/json" --data-binary "@body.json"
```

```cmd
curl -s -X POST http://localhost:8008/ -H "Content-Type: application/json" --data-binary "@body.json"
```

---

## Просмотр HTTP-статуса и заголовков

Флаг `-i` показывает статус и заголовки ответа, флаг `-w` — только код:

**PowerShell:**
```powershell
curl.exe -s -o NUL -w "HTTP %{http_code}`n" -X POST http://localhost:8008/ -H "Content-Type: application/json" -d '{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}'
```

**CMD:**
```cmd
curl -s -o NUL -w "HTTP %{http_code}\n" -X POST http://localhost:8008/ -H "Content-Type: application/json" -d "{\"items\":{\"3\":1},\"deliveryType\":\"Pickup\"}"
```
