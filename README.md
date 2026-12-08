# Dancecolor cart calculation API

Сервис расчёта корзины интернет-магазина на Yii2. Принимает состав корзины, применяет
скидки, считает подарок и доставку, делит оплату между двумя юрлицами и отдаёт суммы по
строкам.

## Что реализовано

- каталог из JSON: категории с вложенностью и скрытыми ветками, товары, акции категорий;
- скидка зарегистрированного покупателя 5%, акция категории (одна на товар, максимальный
  процент с учётом вложенности) и промокод;
- подарок и бесплатная доставка от одного порога; экспресс всегда платный;
- деление заказа на два платежа по юрлицам;
- строгая валидация запроса и единый JSON-конверт ошибок;
- домен без зависимостей от Yii, HTTP-слой на Yii2, тесты PHPUnit и HTTP-смоук.

Правила и принятые трактовки описаны в [docs/DECISIONS.md](docs/DECISIONS.md).

## Запуск

Нужны PHP 8.2+ (проверено на 8.6.0) и Composer 2. Composer резолвит зависимости под 8.2
через `config.platform`, потому что `ezyang/htmlpurifier` (транзитивная зависимость Yii2)
заявляет поддержку только до PHP 8.5; собранный `composer.lock` ставится и на 8.6.

```bash
composer install
php -S 127.0.0.1:8080 -t web web/index.php
```

Сервис поднимается на `127.0.0.1:8080`, эндпоинт — `POST /api/cart/calculate`, демо-страница
корзины — `http://127.0.0.1:8080/cart.html` (Vue 3 через CDN, без сборки; запросы только на
`/api/cart/calculate` этого же origin).

Проверка живого API: скрипт сам поднимает сервер на свободном порту, дергает 200, 422 и
404, проверяет JSON и гасит процесс по `trap`.

```bash
./bin/smoke.sh
```

## Тесты

```bash
composer test
```

PHPUnit 10.5.67 (версия зафиксирована в `composer.lock`), проверено на PHP 8.6.0. В наборе
unit-тесты домена и функциональные тесты HTTP: через реальный `php -S` и через
`yii\web\Application`.

CI: GitHub Actions на PHP 8.2 и 8.5 — `composer install`, `composer test` и
`./bin/smoke.sh` ([.github/workflows/ci.yml](.github/workflows/ci.yml)).

## API

`POST /api/cart/calculate`, `Content-Type: application/json`.

Спецификация OpenAPI: [docs/openapi.yaml](docs/openapi.yaml).

Поля запроса:

- `items[]` — `productId` (строка) и `quantity` (строго целое ≥ 1);
- `customer.registered` — строго boolean, объект необязателен;
- `promoCode` — строка, необязательно (регистр и пробелы не важны);
- `delivery.method` — `pickup`, `courier` или `express`.

Пример запроса:

```json
{
  "customer": {"registered": true},
  "promoCode": " sport5 ",
  "delivery": {"method": "courier"},
  "items": [
    {"productId": "p-whey-900", "quantity": 2},
    {"productId": "p-bcaa-300", "quantity": 1},
    {"productId": "p-shaker-600", "quantity": 2}
  ]
}
```

Тот же запрос через curl:

```bash
curl -s -X POST http://127.0.0.1:8080/api/cart/calculate \
  -H 'Content-Type: application/json' \
  -d '{"customer":{"registered":true},"promoCode":" sport5 ","delivery":{"method":"courier"},"items":[{"productId":"p-whey-900","quantity":2},{"productId":"p-bcaa-300","quantity":1},{"productId":"p-shaker-600","quantity":2}]}'
```

Пример полного ответа (корзина выше порога 5000 ₽: подарок и бесплатный курьер):

```json
{
  "currency": "RUB",
  "calculatedAt": "2026-12-08T15:40:00+03:00",
  "items": [
    {
      "productId": "p-whey-900",
      "name": "Whey Protein 900 г",
      "quantity": 2,
      "unitPrice": 1990,
      "baseAmount": 3980,
      "buyerDiscount": 199,
      "promotion": {
        "id": "promo-protein",
        "name": "Протеин −10%",
        "categoryId": "cat-protein",
        "percent": 10,
        "discount": 378
      },
      "promoCodeDiscount": 170,
      "amount": 3233,
      "legalEntityId": "le-1"
    },
    {
      "productId": "p-bcaa-300",
      "name": "BCAA 300 г",
      "quantity": 1,
      "unitPrice": 1290,
      "baseAmount": 1290,
      "buyerDiscount": 65,
      "promotion": {
        "id": "promo-bcaa",
        "name": "BCAA −15%",
        "categoryId": "cat-bcaa",
        "percent": 15,
        "discount": 184
      },
      "promoCodeDiscount": 52,
      "amount": 989,
      "legalEntityId": "le-1"
    },
    {
      "productId": "p-shaker-600",
      "name": "Шейкер 600 мл",
      "quantity": 2,
      "unitPrice": 490,
      "baseAmount": 980,
      "buyerDiscount": 49,
      "promotion": null,
      "promoCodeDiscount": 47,
      "amount": 884,
      "legalEntityId": "le-2"
    }
  ],
  "subtotal": 6250,
  "discountTotal": 1144,
  "goodsTotal": 5106,
  "promoCode": {
    "code": "SPORT5",
    "percent": 5,
    "discount": 269
  },
  "gift": {
    "id": "gift-shaker",
    "name": "Шейкер-подарок 600 мл",
    "quantity": 1
  },
  "delivery": {
    "method": "courier",
    "price": 0,
    "free": true
  },
  "total": 5106,
  "payments": [
    {
      "legalEntityId": "le-1",
      "legalEntityName": "ООО «ДансКолор Спорт»",
      "amount": 4222
    },
    {
      "legalEntityId": "le-2",
      "legalEntityName": "ИП Смирнов А. В.",
      "amount": 884
    }
  ]
}
```

Все суммы — в целых рублях. Скидка на каждом шаге округляется до рубля, поэтому на малых
суммах фактический процент отличается от номинального: 5% от 10 ₽ — это 1 ₽, то есть 10%.

Подарок — сущность `rules.json`, а не позиция каталога: он не продаётся, его цена 0, и в
`subtotal`, пороги и платежи он не входит.

### Ошибки

Единый конверт для всех ошибок:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Некорректный запрос",
    "details": {
      "items[0].quantity": "Должно быть целым числом не меньше 1"
    }
  }
}
```

| HTTP | `code` | Когда |
|---|---|---|
| 400 | `bad_request` | тело не разбирается как JSON или не является объектом |
| 404 | `not_found` | неизвестный маршрут |
| 405 | `method_not_allowed` | метод не POST |
| 422 | `validation_failed` | типы, обязательные поля, перечисления |
| 422 | `unknown_product` | товара нет в каталоге, `details.productIds` |
| 422 | `promo_code_invalid` | промокод не найден, не начался, просрочен или не достигнута минимальная сумма; причина в `details.reason` |
| 500 | `internal_error` | невалидная конфигурация и прочее; без стека и `details` |

## Решения

Что и почему выбрано — в [docs/DECISIONS.md](docs/DECISIONS.md): порядок скидок, скрытые
категории и скрытые ветки, tie-break акций, границы промокодов, пороги, деление платежей,
округление и обработка ошибок.

## Что не успел и как бы сделал

Обязательные пункты ТЗ закрыты. Ниже — только то, что сознательно не входило в скоуп
тестового и что я добавил бы следующим этапом.

- Кэширование каталога и rate limiting — вне ТЗ: в продакшене вынес бы сборку каталога
  в кэш и добавил лимит запросов на IP.
- Админка каталога — вне ТЗ: сделал бы отдельный редактор JSON с валидацией.
- Авторизация, сессии и хранение корзин — по ТЗ не нужны: сервис остаётся stateless,
  поэтому не добавлял.

## Время

Около 2,5 часов активной работы по таймстемпам сессии. План был на 4 часа; свободное время
ушло бы на пункты из предыдущего раздела — кэширование, лимиты и админку каталога.

## Использование ИИ

ИИ (DeepSeek) использовался для проектирования структуры, черновиков кода, тестов и
документации, а также для разбора спорных мест ТЗ. Арифметику, инварианты и поведение
API проверял прогонами тестов и curl; по ходу работы поправлял ожидания тестов, конфиг
под PHP 8.6 и CSRF-настройки контроллера.

Выгрузка переписки приложена отдельным файлом: [docs/AI_TRANSCRIPT.md](docs/AI_TRANSCRIPT.md).
Это полная выгрузка сообщений пользователя и ответов ИИ (ходы 1–19). Из неё удалены
абсолютные пути (`<repo>`, `<home>`, `<workdir>`), адрес рабочей почты (`<email>`), токены
(`<token>`), идентификатор файла сессии (`<session>`) и упоминания других проектов;
системные напоминания, reasoning и вызовы инструментов в выгрузку не входят.
