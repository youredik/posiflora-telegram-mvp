# Posiflora Growth MVP — Telegram-интеграция

MVP по ТЗ: магазин подключает Telegram-бота, получает уведомления о новых заказах, видит панель статуса интеграции.

**Стек:** PHP 8.4 / Symfony 8 · PostgreSQL 16 · React 19 + TypeScript + Vite · Docker Compose · PHPUnit 13.

---

## TL;DR

```bash
docker compose up --build
# Backend:  http://localhost:8000
# Frontend: http://localhost:5173/shops/1/growth/telegram
```

Backend на старте сам создаст схему и засидит 1 магазин + 8 заказов. По умолчанию Telegram работает в **mock-режиме** — реальных HTTP-запросов наружу нет.

---

## 1. Запуск через Docker (рекомендуемо)

```bash
docker compose up --build
```

Сервисы:
| Сервис   | Порт | Описание                                    |
|----------|------|---------------------------------------------|
| db       | 5432 | PostgreSQL 16                               |
| backend  | 8000 | Symfony + PHP built-in server               |
| frontend | 5173 | Vite dev-server (HMR)                       |

Открыть UI: <http://localhost:5173/shops/1/growth/telegram>.

Остановить и очистить данные:
```bash
docker compose down -v
```

---

## 2. Запуск без Docker

### Backend
Требуется PHP ≥ 8.4 с `pdo_pgsql`, Composer, доступный PostgreSQL.

```bash
cd backend
composer install
# В .env.local положите свой DATABASE_URL, например:
# DATABASE_URL="postgresql://growth:growth@127.0.0.1:5432/growth?serverVersion=16&charset=utf8"
php bin/console app:db:init                  # схема + сид
php -S 0.0.0.0:8000 -t public public/index.php
```

> **Внимание:** `php -S` — встроенный однопоточный сервер, **только для разработки**. В продакшене — `nginx` + `php-fpm` (или RoadRunner / FrankenPHP).

### Frontend
```bash
cd frontend
npm install
npm run dev   # http://localhost:5173
```

---

## 3. Тестовые данные (сид)

Команда `app:db:init` (идемпотентная):
- создаёт/обновляет схему через Doctrine `SchemaTool`,
- если магазинов ноль — добавляет 1 магазин («Главный салон цветов», `id=1`) и 8 заказов (`A-1001`…`A-1008`).

Если нужно «всё снести и засеять заново»:
```bash
php bin/console app:db:init --reset
```

---

## 4. Тесты

```bash
cd backend
php vendor/bin/phpunit --testdox
```

Реализованы 4 теста (3 обязательных из ТЗ + один бонус):

| Тест                                                | Что проверяет                                              |
|-----------------------------------------------------|------------------------------------------------------------|
| `OrderCreationSendsTelegramAndLogsSent`             | Создание заказа → вызван `TelegramClient` → лог `SENT`.    |
| `IdempotencyDoesNotResendOrDuplicateLogs`           | Повторный notify не дёргает Telegram и не плодит логов.    |
| `TelegramFailureDoesNotBlockOrderCreation...`       | Ошибка Telegram → заказ создан, лог `FAILED` с `error`.    |
| `DisabledIntegrationSkipsNotification`              | Если `enabled=false` — Telegram не дёргается, лога нет.    |

Тесты используют SQLite (`var/test.db`) для скорости и изоляции, схема пересоздаётся в `setUp()`.

---

## 5. Telegram: mock или реальный

Переключатель — переменная окружения **`TELEGRAM_MODE`**:

| Значение | Поведение                                                    |
|----------|--------------------------------------------------------------|
| `mock`   | (по умолчанию) `MockTelegramClient` — логирует, ничего не шлёт. |
| `real`   | `RealTelegramClient` → `POST https://api.telegram.org/bot{token}/sendMessage`. |

Включить реальную отправку:
```bash
TELEGRAM_MODE=real docker compose up --build
```

DI-фактика [TelegramClientFactory](backend/src/Telegram/TelegramClientFactory.php) собирает нужную реализацию по env. Интерфейс — [TelegramClientInterface](backend/src/Telegram/TelegramClientInterface.php).

---

## 6. API

| Метод | Путь                                       | Назначение                            |
|-------|--------------------------------------------|---------------------------------------|
| POST  | `/shops/{shopId}/telegram/connect`         | Upsert настроек интеграции.           |
| GET   | `/shops/{shopId}/telegram/status`          | Статус + счётчики за 7 дней.          |
| POST  | `/shops/{shopId}/orders`                   | Создать заказ + отправить уведомление.|
| GET   | `/health`                                  | Health-check.                         |

Примеры:
```bash
# Подключение
curl -X POST http://localhost:8000/shops/1/telegram/connect \
  -H 'Content-Type: application/json' \
  -d '{"botToken":"123:ABC","chatId":"987654321","enabled":true}'

# Заказ → уведомление
curl -X POST http://localhost:8000/shops/1/orders \
  -H 'Content-Type: application/json' \
  -d '{"number":"A-2025","total":2490,"customerName":"Анна"}'

# Статус
curl http://localhost:8000/shops/1/telegram/status
```

---

## 7. Архитектура

```
HTTP (Controller)
  → Service (бизнес-логика)
    → Repository (Doctrine ORM)
    → TelegramClientInterface (Mock | Real)
```

- **Controller** ([backend/src/Controller](backend/src/Controller)) — тонкий: валидация, маршрутизация, маскирование chatId в ответе.
- **Service** ([backend/src/Service](backend/src/Service)) — [`OrderService`](backend/src/Service/OrderService.php), [`TelegramNotificationService`](backend/src/Service/TelegramNotificationService.php), [`TelegramIntegrationService`](backend/src/Service/TelegramIntegrationService.php).
- **Repository** ([backend/src/Repository](backend/src/Repository)) — все запросы к БД, без прямого SQL в сервисах.
- **TelegramClient** ([backend/src/Telegram](backend/src/Telegram)) — внешняя интеграция за интерфейсом.

### Идемпотентность (двойная защита на двух уровнях)

**HTTP-уровень** — повторный `POST /orders` с тем же `number` для того же магазина:
- В таблице `orders` стоит `unique(shop_id, number)`.
- `OrderService::createOrder` сначала ищет существующий — если есть, возвращает его и `notify="skipped"`.
- `UniqueConstraintViolationException` при гонке двух параллельных запросов обрабатывается тем же способом.

**Telegram-уровень** — повторный notify для уже отправленного заказа:
- В `telegram_send_log` стоит `unique(shop_id, order_id)`.
- Перед отправкой `TelegramNotificationService` проверяет `findByShopAndOrder` — если запись есть, отправка пропускается.

### Не валим заказ из-за Telegram

`OrderService::createOrder()` оборачивает уведомление в `try/catch`. Любая ошибка (HTTP, transport, exception) → `notifyStatus = "failed"`, лог `FAILED` пишется, **заказ создаётся**.

---

## 8. Допущения / упрощения MVP

- **Авторизации нет** — MVP, любой может дёрнуть API. В реальности — JWT/session + шифрование `bot_token` at rest.
- **Идемпотентность HTTP-уровня по `(shop_id, number)`** — повторный `POST /orders` с тем же `number` молча возвращает существующий заказ и `notify=skipped`, **даже если `total`/`customerName` отличаются** (берутся значения из первого запроса). Это стандартная upsert-семантика; на проде корректнее ввести явный `Idempotency-Key` header и при mismatch payload отвечать `409 Conflict`.
- **Миграция `unique(shop_id, number)` на boevoy таблице** требует предварительной дедупликации — наш `app:db:init` через `updateSchema` сделает `ALTER TABLE ... ADD CONSTRAINT`, который **упадёт**, если уже есть дубли. В проде — отдельная миграция: сначала dedup, потом constraint.
- **chat_id маскируется** в `GET /status` и в JSON-ответе `POST /telegram/connect`. В БД лежит в чистом виде (это нужно для отправки). В проде стоит шифровать `bot_token` (например, libsodium) и хранить ключ в KMS/Vault.
- **Отправка синхронная** — внутри запроса `POST /orders`. Telegram-API тормозит? Заказ всё равно создастся (try/catch), но HTTP-ответ задержится. См. п.9.
- **Сид через `app:db:init`** — встроенная Symfony-команда. Doctrine Migrations намеренно опущены — для 4 таблиц это лишний boilerplate в рамках 2-4 часов.
- **Тесты на SQLite** — быстрее, не требуют поднимать PG. Production-схема — PostgreSQL.
- **CORS — минимальный**, разрешает `localhost`/`127.0.0.1`. В проде — `nelmio/cors-bundle` + whitelist.
- **Frontend без роутера** — один экран, `shopId` парсится из `window.location`. Default = 1 (засиженный shop).
- **Логирование токенов** — `bot_token` не попадает в логи. Защита на двух уровнях:
  - `MockTelegramClient` / `RealTelegramClient` — не пишут токен сами.
  - `TokenScrubbingLogger` декорирует `@logger` и маскирует `/bot<id>:<token>/` → `/bot<id>:***/` в любых сообщениях (в т.ч. в авто-логах `symfony/http-client`).

---

## 9. Что бы доделал дальше (роадмап / темы интервью)

Вопросы из раздела 13 ТЗ — заранее проработаны.

### Async-отправка
В MVP уведомление идёт в том же HTTP-запросе. Production-вариант:
- Symfony Messenger + Doctrine transport (на старте) или Redis/RabbitMQ.
- На создании заказа диспатчится `SendTelegramOrderNotification($orderId)`.
- Воркер (`bin/console messenger:consume`) обрабатывает асинхронно.
- Доска идемпотентности (`telegram_send_log`) остаётся центральным гарантом.

### Ретраи
- В Messenger включить retry-стратегию: `max_retries=5`, `delay=1s`, `multiplier=2`, `max_delay=60s`.
- На terminal-failed (4xx от Telegram, например, неверный chat_id) — записать `FAILED`, не ретраить.
- Cron `messenger:consume failed --time-limit=60` для разгребания DLQ.

### Безопасность токенов
- `bot_token` шифровать (libsodium secret-box) с ключом из env/Vault.
- В логах никогда не светить токен — только последние 4 символа.
- Маскирование `chat_id` в API-ответах уже сделано.
- Прав доступа к админке + аудит-лог изменений интеграции.

### Мониторинг интеграции
- Метрика `telegram_send_total{status,shop}` (Prometheus).
- Алерт: `rate(telegram_send_total{status="FAILED"}[5m]) > 0.1` или процент `FAILED > 5%` за окно.
- На `/health` подмешать проверку доступности Telegram API (опционально).
- Дашборд: SENT vs FAILED, p95 latency отправки, кол-во магазинов с включённой интеграцией.

### Границы MVP
- **Внутри MVP**: подключение, идемпотентная отправка, статус, тесты, Docker.
- **Вне MVP**: auth, шифрование токенов, очередь, ретраи, метрики, webhook-режим (получение апдейтов от Telegram), полноценная админка.

---

## 10. Структура репозитория

```
.
├── backend/                         # Symfony 8 / PHP 8.4
│   ├── src/
│   │   ├── Command/InitDbCommand.php
│   │   ├── Controller/{Telegram,Order,Health}Controller.php
│   │   ├── Entity/{Shop,TelegramIntegration,Order,TelegramSendLog}.php
│   │   ├── Enum/SendStatus.php
│   │   ├── EventListener/CorsListener.php
│   │   ├── Repository/*.php
│   │   ├── Service/{OrderService,TelegramNotificationService,TelegramIntegrationService,ChatIdMasker}.php
│   │   ├── Service/Dto/{OrderCreationResult,TelegramStatusDto}.php
│   │   └── Telegram/{TelegramClientInterface,RealTelegramClient,MockTelegramClient,TelegramClientFactory,TelegramSendResult}.php
│   ├── tests/Service/OrderServiceTest.php
│   ├── tests/Telegram/StubTelegramClient.php
│   ├── Dockerfile
│   └── docker-entrypoint.sh
├── frontend/                        # Vite + React 19 + TS
│   ├── src/{App.tsx,api.ts,pages/TelegramPage.tsx}
│   └── Dockerfile
├── docker-compose.yml
├── .env.example
└── README.md (вы здесь)
```

---

## 11. Примечание по разработке

Этот MVP собран с использованием **Claude Code** (см. вакансию — это в plus-листе). Архитектурные решения, тесты и роадмап обсуждены и обоснованы выше; код намеренно компактный, без преждевременных абстракций.
