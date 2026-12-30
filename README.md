# Интернет-магазин: полный проект

Микросервисная архитектура интернет-магазина.
Стек: **React + TypeScript** (фронт), **Laravel** (все бэкенд-сервисы, каждый — отдельное приложение), **Symfony** (auth-service), **RabbitMQ** (события), **Redis** (корзина, сессии, блокировки, кэш), **WebSocket** (live-обновления на Laravel Reverb), REST (команды).

---

## 1. Общая архитектура

```
                      ┌──────────────────────────────────────┐
                      │            React Frontend             │
                      │  REST (CRUD, первый рендер)           │
                      │  + WebSocket (live-события)           │
                      └───────────────┬──────────────────────┘
                                      │
                      ┌───────────────▼──────────────────────┐
                      │        Traefik — API Gateway          │
                      │  /api/v1/*  → сервисы (CORS, limiter) │
                      │  /app/*     → ws-gateway-reverb       │
                      │  /broadcasting/auth → ws-gateway-fpm  │
                      └───────────┬──────────────────────────┘
              REST (команды)      │      WS (live-события)
        ┌───────────────┬─────────▼───┐
   ┌────▼─────┐   ┌─────▼─────┐  ┌────▼──────────────────┐
   │ auth-svc │   │ cart-svc  │  │ order-service         │
   │          │   │ (Redis)   │  │ (saga-оркестратор)    │
   └──────────┘   └───────────┘  └────────┬──────────────┘
        │                        │
   ┌────▼────────────────────────▼────────────────────────┐
   │                     RabbitMQ                          │
   │  order-events · payment-events · stock-events         │
   │  shipment-events · catalogue-events · billing-events  │
   └────┬──────────┬──────────┬──────────┬───────────┬─────┘
        │          │          │          │           │
   ┌────▼────┐ ┌───▼──────┐ ┌─▼────────┐ ┌▼────────┐ ┌▼──────────────┐
   │inventory│ │payment-svc│ │shipping  │ │ws-gateway│ │analytics-svc │
   │(stock)  │ │          │ │service   │ │→ Reverb  │ │(read-модель) │
   └─────────┘ └──────────┘ └──────────┘ └─────────┘ └───────────────┘

   payment-svc ──HTTP──▶ mock-bank (фейковый банк: счета, платежи, переводы)
   payment.succeeded ──▶ billing-service: сформировать чек по заказу
```

Три канала связи:

1. **REST** — запрос-ответ: CRUD, первый рендер страниц.
2. **RabbitMQ** — надёжные доменные события между сервисами (persistence, retry, DLQ).
3. **WebSocket** — доставка изменений на фронт в реальном времени: RabbitMQ → relay-консьюмер → Laravel Reverb → подписанный клиент.

---

## 2. Сервисы и их границы

| Сервис | Владеет | Задачи |
|---|---|---|
| **auth-service** | пользователи, сессии | регистрация, логин, JWT/refresh |
| **catalogue-service** | товары, категории, атрибуты | CRUD каталога |
| **inventory-service** | остатки (stock) | резерв, списание, пополнение |
| **cart-service** | корзины | корзина пользователя (хранится в Redis) |
| **order-service** | заказы | создание заказа, **оркестратор саги** |
| **payment-service** | транзакции | оплата/возврат через фейковый банк (mock-bank) |
| **shipping-service** | доставки | доставка, статусы, трекинг |
| **pricing-service** | цены, скидки, купоны | расчёт цены, промокоды |
| **billing-service** | чеки (receipts) | формирование чеков по оплаченным заказам |
| **review-service** | отзывы, рейтинги | отзывы на товары |
| **analytics-service** | read-модель продаж | дашборды, рекомендации |
| **notification-service** | уведомления | email/SMS/пуши + outbox для офлайна |
| **ws-gateway** | ws-соединения | Laravel Reverb: приватные каналы `user.{id}.orders` / `user.{id}.receipts`, relay RabbitMQ → WebSocket |
| **mock-bank** | фейковые счета/платежи | Python/FastAPI, in-memory: счета, карты, платежи (списание со счёта + webhook), переводы, возвраты |

**Правило границ:** каждый сервис — единственный владелец своих данных. Никто не трогает чужую БД напрямую — только через REST или события.

---

## 3. Синхронное vs асинхронное

**Синхронно (REST через gateway):**

- CRUD пользователей, товаров, отзывов, корзина
- Просмотр каталога, карточки товара
- Чтение цены/остатков (из кэша Redis)

**Асинхронно (RabbitMQ):**

- `order.created / approved / cancelled / failed`
- `payment.succeeded / failed / refunded`
- `stock.reserved / released / deducted`
- `shipment.created / delivered`
- `catalogue.product.created / updated / deleted`
- `catalogue.category.created / updated / deleted`
- `receipt.created / receipt.refunded` (billing)

**Правило:** команда с мгновенным ответом пользователю → синхронно. Соединение сервисов, каскады, агрегация, уведомления → событиями.

---

## 4. Ключевой сценарий: оформление заказа (Saga)

`order-service` — оркестратор. Каждый шаг — событие, каждый сбой компенсируется:

```
1. order.created ──► inventory: резерв stock
        └─ stock.reserved ──► payment: списание через mock-bank
                └─ payment.succeeded ──► billing: сформировать чек
                        └─ billing: receipt.created ──► shipping: создать доставку
                                └─ shipment.created ──► order: APPROVED
```

**Компенсации (откат):**

```
payment.failed ──► inventory: stock.released
shipping.failed ──► payment: refund
```

`order-service` хранит состояние саги, переводит по событиям, повторяет упавшие шаги через DLQ + retry.

---

## 5. RabbitMQ — топология и надёжность

```
exchanges (topic):
  order-events     → order.created / order.awaiting_payment / order.paid / order.cancelled / order.failed
  payment-events   → payment.succeeded / payment.failed
  stock-events     → stock.reserved / stock.reservation_failed / stock.released
  billing-events   → receipt.created
  catalogue-events → catalogue.product.created/updated/deleted, catalogue.category.*
  shipment-events  → shipment.created/delivered                  (запланировано)

консьюмеры: saga-шаги (q.order-saga), inventory (q.inventory-stock), billing (q.billing-receipts),
            ws-relay (q.ws-relay), outbox:relay (catalogue-events)
```

- **Outbox** — пока только в `catalogue-service`: запись в БД и строка в `outbox_events` в одной транзакции, отдельная команда `outbox:relay` публикует в RabbitMQ. Остальные сервисы публикуют после коммита (`DB::afterCommit` + джоба) — при падении между коммитом и публикацией событие теряется, это известный хвост (раскатка outbox — в бэклоге).
- **Идемпотентность** — обработка под `Cache::lock` + таблица обработанных `event_id` (плюс unique-индексы на бизнес-ключах); повторная доставка не дублирует эффект.
- **DLQ** — упавшее сообщение делает `nack` без `requeue` и уходит в `dlx` → `q.<svc>-dlq`; разбирает команда `events:consume-dlq`.
- **Воркеры** — консьюмеры живут в `-cli` контейнерах под supervisord, `prefetch=1`, `ack` после обработки.

---

## 6. Redis — все роли

| Назначение | Детали |
|---|---|
| **Сессии/токены** | refresh-tokens, чёрные списки |
| **Корзина** | cart-service хранит корзины здесь (с TTL для «брошенных») |
| **Кэш каталога** | карточки товаров, списки, популярные товары |
| **Кэш прайсинга** | скидки и купоны |
| **Rate limiting** | лимиты на gateway (логин, поиск, заказы) |
| **Распределённые блокировки** | идемпотентность, резерв одного товара |

**Разделение ролей:** RabbitMQ — надёжный транспорт событий; Redis — скорость (кэш, блокировки, сессии). Не смешиваем.

**Redis и WebSocket не связаны:** relay-консьюмер публикует событие сразу в Reverb, минуя Redis. Pub/Sub понадобится только если у Reverb появится больше одной реплики (`REVERB_SCALING_ENABLED=true`) — сейчас реплика одна.

---

## 7. CQRS: запись ≠ чтение

```
Запись:  catalogue-service / inventory-service / order-service (свои БД)
Чтение:  analytics-service + catalogue-read (read-модель)

analytics-service DB:
  product_sales(product_id, revenue, sold_qty)
  orders_by_status(status, count)
  top_products, recommendation_scores

catalogue-read (read-модель для фронта):
  product_view(id, name, price, stock, rating) — 1 запрос вместо 4
```

Read-модель строится событиями из всех сервисов. Фронт получает каталог одним запросом с кэшем в Redis.

---

## 8. WebSocket — live-обновления

### 8.1 Поток события

```
order-service: order.paid (data: order_id=42, user_id=7)
   │  exchange order-events, routing key order.paid
   ▼
q.ws-relay (durable; ошибка → nack → dlx → q.ws-dlq)
   │  ws-gateway-cli: events:consume-relay → App\Consumer\WSMessageHandler
   ▼
Broadcast::private('user.7.orders')->as('order.paid')->sendNow()
   │  HTTP-API Reverb: ws-gateway-reverb:8080/apps/1/events
   ▼
Laravel Reverb → клиент, подписанный на private-user.7.orders
```

ws-gateway — отдельный сервис на **Laravel Reverb** (Pusher-протокол), а не самописный сокет-сервер. Роль сервиса — инфраструктурный адаптер AMQP → WebSocket: доменной логики нет, своего состояния в БД тоже.

Два решения, которые определяют поведение:

- **Redis в цепочке нет.** Одна реплика Reverb публикует и доставляет сама; Redis Pub/Sub понадобится только при `replicas > 1` (`REVERB_SCALING_ENABLED=true`), сейчас не включён.
- **`sendNow()`, а не `send()`.** `send()` заворачивает доставку в `BroadcastEvent implements ShouldQueue`: консьюмер делает `ack` раньше фактической отправки, и при реальной очереди событие теряется без следа в DLQ. С `sendNow()` `ack` идёт после публикации в Reverb, а сбой доставки даёт `nack` → сообщение уходит в `q.ws-dlq`.

Состав сервиса: `-nginx` (принимает `/broadcasting/auth`), `-fpm` (guard + подпись канала), `-reverb` (сам WS-сервер, внутри сети `:8080`), `-cli` (relay-консьюмер под `supervisord-relay.conf`). Наружу ничего не публикуется — только через Traefik.

### 8.2 Каналы

| Канал в протоколе | Шаблон | Кто подписан | События |
|---|---|---|---|
| `private-user.{id}.orders` | `user.{id}.orders` | владелец заказов | `order.created`, `order.awaiting_payment`, `order.paid`, `order.cancelled`, `order.failed` |
| `private-user.{id}.receipts` | `user.{id}.receipts` | владелец чека | `receipt.created` |

- Единственный источник имён — `App\Broadcasting\Channels` (константы + `orders()`/`receipts()`); его же читает `routes/channels.php`, поэтому шаблон и авторизация не разъезжаются.
- В шаблоне **нет** префикса `private-`: его добавляет `PrivateChannel` на сервере и клиентская библиотека при подписке.
- Разделитель — точка, не двоеточие: Pusher-протокол разрешает в имени `[A-Za-z0-9_=@,.;-]`, а клиентская библиотека имя с `:` может отвергнуть.
- Авторизация: `routes/channels.php` пускает в канал, только если `id` из JWT равен `{id}` в имени канала. Свой канал — 200 с подписью, чужой — 403.
- Остальные комнаты из ранней версии дизайна (`order:{id}`, `product:{id}:stock`, `admin:dashboard`, `user:{id}:cart`) не реализованы. Подписки в relay тоже явные: 5 routing keys на `order-events` + `receipt.created` на `billing-events`, wildcard нет.

### 8.3 Протокол

Транспорт — стандартный Pusher-протокол поверх WebSocket: подписки, подписи, ping/pong. Своего «конверта сообщений» нет, на клиенте — `pusher-js`.

```ts
const ws = new Pusher(import.meta.env.VITE_REVERB_APP_KEY, {
  wsHost: import.meta.env.VITE_REVERB_HOST,          // localhost
  wsPort: Number(import.meta.env.VITE_REVERB_PORT),  // 8080 — Traefik
  forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
  enabledTransports: ['ws', 'wss'],
  authEndpoint: 'http://localhost:8080/broadcasting/auth',
  auth: { headers: { Authorization: `Bearer ${token}` } },
});

const orders = ws.subscribe(`private-user.${userId}.orders`);
orders.bind('order.paid', (payload) => setStatus(payload.data.status));
```

Сообщение от сервера:

```json
{
  "event": "order.paid",
  "channel": "private-user.7.orders",
  "data": {
    "event_id": "3ce2908e-8cd5-455a-9b5c-00027cff3a65",
    "event_type": "order.paid",
    "occurred_at": "2026-11-10T17:42:22+00:00",
    "data": { "order_id": 42, "user_id": 7 }
  }
}
```

`event` — тип доменного события (тот же, что routing key), по нему и делается `bind`. Внутри `data` — исходный конверт: `event_id` нужен для дедупликации, `occurred_at` — для сортировки, `data` — доменные поля.

Состав `data` по событиям (как их публикуют продюсеры):

| Событие | Поля в `data` |
|---|---|
| `order.created` | `order_id`, `items`, `user_id` |
| `order.awaiting_payment` | `order_id`, `amount`, `currency`, `user_id` |
| `order.paid` | `order_id`, `user_id` |
| `order.cancelled` | `order_id`, `user_id` |
| `order.failed` | `order_id`, `items`, `user_id` |
| `receipt.created` | `receipt_id`, `order_id`, `total`, `user_id` |

### 8.4 Авторизация и жизненный цикл соединения

1. Логин в auth-service → JWT (HS256, `sub` = user id, TTL 3600 с).
2. Клиент открывает WS: `ws://localhost:8080/app/1?protocol=7&client=js&version=…` — ключ приложения (`REVERB_APP_KEY`) идёт в пути, как в Pusher.
   Traefik-роутер `ws-app`: `PathPrefix(/app/)` → `ws-gateway-reverb:8080`. CORS-мидлварь сюда не вешается: на WS-хендшейк CORS не действует, `Origin` проверяет сам Reverb (`allowed_origins`). Слэш в правиле обязателен — иначе под `PathPrefix(/app)` попадёт ещё и `/apps/{id}/events` (HTTP-API публикации, снаружи ему делать нечего).
3. Reverb присылает `pusher:connection_established` с `socket_id`.
4. Клиент просит подпись канала: `POST /broadcasting/auth` с `Authorization: Bearer`, `socket_id` и `channel_name=private-user.7.orders`.
   Traefik-роутер `ws-auth`: точный `Path(/broadcasting/auth)` → `ws-gateway-nginx` → fpm (именно `Path`, чтобы не поймать `/broadcasting/auth/...`), с мидлварями `cors` и `ratelimit`.
5. fpm проверяет JWT **локально** — `Company\Jwt\TokenParser`, HS256, без похода в auth; затем `routes/channels.php` сверяет `id` с `{id}` канала и HMAC на `REVERB_APP_SECRET` возвращает `{"auth":"1:<hex>"}`.
6. Клиент шлёт `pusher:subscribe` с этой подписью, Reverb проверяет HMAC сам и добавляет сокет в канал.
7. Битый, пустой или просроченный токен → **403** на `/broadcasting/auth` (это `AccessDeniedHttpException` из `BroadcastController`, а не 401). Фронт на 403 делает refresh/перелогин и повторную подписку.
8. Heartbeat — на стороне Reverb (`ping_interval` 60 с), клиент отвечает `pong`; `pusher-js` реконнектится сам. При реконнекте `socket_id` новый, поэтому подпись запрашивается заново — кешировать её нельзя.
9. Подписка проверяется один раз на соединение: если токен истёк, уже открытый сокет продолжит получать события до реконнекта. Для коротких сессий это нормально, но не стоит рассчитывать на WS как на механизм авторизации — REST всё равно проверяет токен на каждом запросе.

### 8.5 Чего нет (сознательно)

- **Офлайновой доставки.** События, пришедшие пока клиент был офлайн, теряются: ни Redis-очередей, ни истории сообщений нет. После реконнекта фронт перечитывает состояние по REST (первый рендер + инвалидация кеша) — WS это только ускоритель, а не источник истины.
- **Масштабирования Reverb.** Реплика одна. Вторая без `REVERB_SCALING_ENABLED=true` и Redis даст два независимых сервера: клиент, подключённый к одному, не получит события из другого.
- **Wildcard-подписок и «третьих» каналов.** Только два канала и явный список routing keys.
- **`consume-dlq` в ws-gateway.** DLX биндится по `#`, поэтому в `q.ws-dlq` падают копии падений всех сервисов — разбирать их внутри ws-сервиса бессмысленно.

---

## 8.6 Mock Bank — фейковый банк на Python/FastAPI

Сервис, имитирующий реальный банк/платёжный шлюз, чтобы проводить оплату заказов без реальных денег. **Python + FastAPI** (Pydantic-модели, автодоки `/docs`), **данные in-memory**, **порт 8005** (внутри сети compose: `mock-bank` → `$PORT=8080`). Выбор Python обусловлен планами на DataScience/DataAnalytics — банк служит полигоном для изучения языка.

### Роль в архитектуре

```
payment-service  ──HTTP──▶ mock-bank (фейковый банк)
   (создаёт платёж,         │  списывает со счёта,
    шлёт webhook_url)       │  шлёт webhook (succeeded/failed/refunded)
                    ┌───────┴────────┐
                    │  in-memory store │
                    │  accounts, cards, payments, transfers
                    └─────────────────┘
```

### Модель данных (in-memory)

- `Account(id, owner, currency, balance)` — баланс в **копейках (`int`)**, не float
- `Card(id, account_id, number, blocked)`
- `Payment(id, order_id, amount, currency, account_id, status, webhook_url)`
  - статусы: `pending → succeeded | failed`, далее `refunded`
- `Transfer(id, from_account_id, to_account_id, amount)`

### API банка

| Метод | Что делает |
|---|---|
| `POST /api/accounts` | создать счёт `{ owner, currency, initial_balance }` → 201 |
| `GET /api/accounts/{id}` | счёт + баланс |
| `GET /api/accounts` | список счетов |
| `POST /api/accounts/{id}/cards` | выпустить карту (номер генерируется) |
| `GET /api/cards/{id}` | карта |
| `POST /api/cards/{id}/block` | заблокировать карту |
| `POST /api/payments` | платёж `{ order_id, amount, currency, account_id, webhook_url, status? }` → `{ payment_id, status }` + сразу webhook |
| `GET /api/payments/{id}` | статус платежа |
| `POST /api/payments/{id}/refund` | возврат — вернуть деньги на счёт + webhook `refunded` |
| `POST /api/transfers` | перевод `{ from_account_id, to_account_id, amount }` между счетами |

### Ключевые правила

- **Балансы — целые числа (копейки)**; суммы из JSON конвертируются `рубли → копейки` на входе и обратно на выходе. Никаких float для денег.
- **Без отрицательных балансов** → `failed` с причиной `insufficient_funds` (или переданный в запросе `status: "failed"`).
- **Webhook** — обычный POST на `webhook_url` без retry (оплата и сага переживают одноразовый сбой). Асинхронный фоновый task (`BackgroundTasks`/thread), чтобы не блокировать ответ `payment_id`.
- Платёж **списывает с реального счёта банка** (`account_id`), а не просто эмулирует статус.
- `refund` — простой возврат (баланс + статус `refunded`); лог операций можно добавить позже.
- Зависимости минимальны: `fastapi`, `uvicorn`. Всё остальное — из экосистемы (Pydantic).

**Важно:** счёт — не «реальный банк извне», а счёт внутри нашего mock-bank (эмуляция). Списание/пополнение идёт по нему.

### Связь с сагой

```
order.created ──► inventory: stock.reserved
   stock.reserved ──► payment-service: создать платёж
        payment-service ──HTTP──► mock-bank POST /api/payments
             mock-bank: списывает со счёта → succeeded/failed
             mock-bank ──webhook──► payment-service POST /api/v1/payment/{id}/webhook
        payment.succeeded ──► billing: чек ──► shipping: доставка
        payment.failed ──► inventory: stock.released  (компенсация в будущем)
        refund запроса → mock-bank refund → payment.refunded
```

### Структура сервиса

```
services/mock-bank/
  requirements.txt           fastapi, uvicorn
  app/
    main.py                  FastAPI-приложение + роуты
    models.py                Pydantic-модели (запросы/ответы)
    store.py                 in-memory хранилище + операции по счетам/платежам
    webhook.py               POST webhook на webhook_url (background task)
  docker/mock-bank.dockerfile   python:3.12-slim → uvicorn app.main:app
```

Сборка в docker — **отдельный** `mock-bank.dockerfile` (общий `docker/dockerfile` — PHP-специфичный). В compose: порт `8005:8080`, команда запуска `uvicorn app.main:app --host 0.0.0.0 --port 8080`, `depends_on: payment-nginx`.

---

## 8.7 Чеки (billing-service)

`billing-service` — отдельный сервис, владеющий чеками. Формирует чек после успешной оплаты заказа.

### Поток

```
payment.succeeded (RabbitMQ)
   └─► billing-service: сформировать чек по заказу
           └─ состав: товары, цены, скидки, НДС/налоги, итого
           └─ статус: CREATED / PRINTED / RETURNED
           └─ событие receipt.created → ws-relay → фронт
payment.refunded
   └─► billing-service: возвратный чек (receipt.status = RETURNED)
```

### Состав чека

```
receipt {
  id, order_id, user_id,
  items: [{ product_id, name, qty, unit_price, discount, tax }],
  total, tax_total, currency,
  status: CREATED | PRINTED | RETURNED,
  created_at
}
```

### REST и UI

- `GET /receipts/{id}` — просмотр чека
- `GET /orders/{id}/receipt` — чек по заказу
- `GET /users/{id}/receipts` — «Мои чеки» (React-страница)
- **Печать / скачать PDF** — кнопка в UI

### WebSocket

- `receipt.created` → канал `private-user.{id}.receipts` → чек появляется у покупателя в реальном времени.
- Payload: `{ event_id, event_type: "receipt.created", occurred_at, data: { receipt_id, order_id, total, user_id } }` — фронту хватает `receipt_id`, чтобы открыть чек по REST.

---

## 9. React-фронтенд

**Структура страниц:** каталог, карточка товара, корзина, оформление заказа, статус заказа, **мои чеки**, личный кабинет, админка.

**Ключевые решения:**

- Общается **только с API Gateway** (REST + WebSocket), никогда напрямую с сервисами.
- `TanStack Query` (React Query) — кэширование, инвалидация, first-рендер.
- Formik + yup — формы и валидация.
- Хук-аналог observer:

```tsx
function useOrder(orderId: number, userId: number) {
  const query = useQuery(["order", orderId], () => api.getOrder(orderId));
  const { data } = useSocketEvent(`private-user.${userId}.orders`);  // канал из Channels

  useEffect(() => {
    if (data?.event_type === "order.paid" && data.data.order_id === orderId) {
      queryClient.invalidateQueries(["order", orderId]);
    }
  }, [data]);

  return query;
}
```

- **WebSocket не заменяет REST**: первый рендер и CRUD — REST; WS — только сигнал «перечитай/перерисуй».
- Каналы те же, что на бэкенде: `private-user.{id}.orders` и `private-user.{id}.receipts`. Имена стоит держать в одном клиентском модуле, чтобы не рассыпать шаблон по компонентам.
- Дедупликация событий по `event_id`: после реконнекта возможны повторы (at-least-once на уровне очереди).

**Сценарий покупки:**

1. Каталог (REST + кэш Redis) → карточка товара (остаток/цена из read-модели).
2. Корзина (REST, хранится в Redis).
3. Оформление → `order-service` запускает сагу.
4. Оплата через **mock-bank** → `billing-service` формирует чек.
5. Пользователь видит страницу заказа → **WebSocket** доставляет `order.awaiting_payment`, `order.paid`, `order.failed`, `order.cancelled`, `receipt.created` — статус и чек появляются в реальном времени.

---

## 10. Данные по сервисам

```
auth-svc:      users(id, email, hash, role)
catalogue-svc: products(id, name, category_id, attributes), categories
inventory-svc: stock(product_id, qty, reserved)
cart-svc:      carts(user_id, items[{product_id, qty}])      ← Redis
order-svc:     orders(id, user_id, total, status, items[], saga_state)
payment-svc:   transactions(id, order_id, amount, status)
shipping-svc:  shipments(id, order_id, address, status)
pricing-svc:   prices(product_id, base), coupons(code, rule)
billing-svc:   receipts(id, order_id, items[], total, tax_total, status)
review-svc:    reviews(id, product_id, user_id, rating, text)
analytics-svc: product_sales, orders_by_status, top_products
mock-bank:     accounts(id, balance, currency), payments(id, from, amount, order_id, status), transactions(...)
```

---

## 11. Отказоустойчивость и масштабирование

- **RabbitMQ** — события не теряются (outbox, DLQ, retry).
- **Идемпотентность** на всех консьюмерах (блокировки + `eventId`).
- **WS-доставка** — at-least-once на уровне очереди: сбой публикации в Reverb даёт `nack` → `q.ws-dlq`, дубли клиент отсекает по `event_id`. Сам Reverb — одна реплика; горизонтальное масштабирование требует `REVERB_SCALING_ENABLED` + Redis.
- **Heartbeat + reconnect** делает `pusher-js`; после реконнекта подписка оформляется заново (новый `socket_id` → новая подпись).
- **Офлайн-события не хранятся**: WS — ускоритель, истина — REST.
- Сага компенсируется: нет «зависшего» наполовину оформленного заказа.

---

## 12. Структура монорепо

```
ecommerce/
├── docker-compose.yml              # инфраструктура + все сервисы
├── .env                            # общие секреты (POSTGRES_* , JWT_SECRET, ...)
├── README.md
│
├── infra/                          # общая инфраструктура
│   ├── redis/
│   │   └── redis.conf              # AOF, eviction policy
│   ├── rabbitmq/
│   │   ├── definitions.json        # виртуальные хосты, обмены, очереди, DLQ
│   │   └── rabbitmq.conf
│   ├── traefik/                    # API Gateway (обратный прокси)
│   │   └── traefik.yml
│   └── migrations/                 # init-скрипты БД по сервисам
│       ├── auth/
│       ├── catalogue/
│       ├── order/
│       └── ...
│
├── company/                        # общий PHP-код (path-репозиторий Composer)
│   ├── src/                        # Envelope, EventBus (Amqp/Fake), Consumer, MessageHandler, AlreadyProcessed
│   ├── src/Jwt/                    # TokenParser (HS256, локальная проверка) + провайдер
│   └── composer.json               # company/event-bus, PSR-4 Company\EventBus + Company\Jwt
│
├── services/                       # КАЖДЫЙ сервис = отдельное приложение
│   ├── auth-service/               (Symfony 8.1: /auth/*, opaque refresh в Redis)
│   ├── catalogue-service/          (/catalogue/*, товары, категории, outbox)
│   ├── inventory-service/          (остатки, резерв — Jobs)
│   ├── cart-service/               (корзина в Redis)
│   ├── order-service/              (сага — SagaManager, SagaState)
│   ├── payment-service/            (HTTP-клиент mock-bank)
│   ├── shipping-service/
│   ├── pricing-service/            (цены, купоны)
│   ├── billing-service/            (чеки — модель Receipt)
│   ├── review-service/
│   ├── notification-service/
│   ├── analytics-service/          (read-модель)
│   ├── mock-bank/                  (фейковый банк на Python/FastAPI + in-memory)
│   └── ws-gateway/                 (Laravel Reverb: приватные каналы + relay)
│
├── frontend/                       # React SPA (CRA + TS)
│   ├── src/
│   │   ├── api/                    # REST-клиент (gateway)
│   │   ├── ws/                     # socket-клиент, useSocketEvent
│   │   ├── stores/                 # MST-сторы (как в Book App)
│   │   ├── pages/
│   │   ├── components/
│   │   ├── styles/
│   │   └── types/
│   └── package.json
│
└── tests/
    ├── e2e/                        # Playwright: полный цикл покупки
    └── contract/                   # Pact: контракты сервисов
```

Каждый сервис — **самодостаточное приложение** (свой `composer.json`, свои миграции, свой Dockerfile), делится кодом через общий пакет `company/event-bus` (Composer repository: path).

### Структура одного сервиса (пример `order-service`)

```
order-service/
├── app/
│   ├── Http/
│   │   ├── Controllers/OrderController.php   # POST /orders, GET /orders/{id}
│   │   ├── Requests/StoreOrderRequest.php    # валидация
│   │   └── Resources/OrderResource.php
│   ├── Models/
│   │   ├── Order.php                         # статус, items, saga_state
│   │   └── OutboxEvent.php                   # outbox-таблица
│   ├── Services/
│   │   ├── Saga/
│   │   │   ├── SagaManager.php               # движок саги
│   │   │   └── SagaState.php                 # enum состояний саги
│   │   └── PricingClient.php                 # HTTP → pricing-service
│   ├── Events/                               # доменные события приложения
│   ├── Listeners/                            # реакция на события (в т.ч. RabbitMQ)
│   ├── Jobs/PublishOutbox.php                # релизер: БД → RabbitMQ
│   └── Outbox/OutboxPublisher.php            # публикация в event-bus
├── config/
│   ├── queue.php                             # драйвер rabbitmq
│   ├── database.php                          # своя PostgreSQL
│   └── services.php                          # pricing/bank URLs
├── database/migrations/                      # orders, outbox_events
├── routes/api.php
├── tests/
├── Dockerfile
├── composer.json                             # + packages/contracts, packages/event-bus
└── .env
```

**RabbitMQ:** пакет `vladimir-yuldashev/laravel-queue-rabbitmq` (очереди) + `php-amqplib` для topic-обменов. **WebSocket:** Laravel Reverb (сервер + broadcast, комнаты). **Redis:** встроенные cache/queue/блокировки.

---

## 13. docker-compose

Всё лежит в `docker/docker-compose.yml` (проект `docker`, сеть `microservice-net`). Образы собираются из одного `docker/dockerfile` с `ARG SERVICE_NAME` и двумя target'ами — `nginx` и `runtime`; entrypoint при старте прогоняет миграции, затем `config:cache`/`route:cache`, а при `RUN_MODE=cli` запускает supervisord.

### 13.1 Состав стека

| Группа | Что |
|---|---|
| Инфраструктура | `redis`, `rabbitmq`, `gateway` (Traefik v3) |
| Сервисы | пары `<svc>-nginx` + `<svc>-fpm`; у order/inventory/billing/payment/catalogue и ws-gateway ещё `<svc>-cli` |
| Вне стека | `mock-bank` (Python/FastAPI, свой Dockerfile) |

Профилей нет: `make up` поднимает всё сразу. Наружу опубликованы только `gateway:8080`, `redis:6379`, `rabbitmq:5672/15672`, `mock-bank:8005` и отладочные порты `8001–8004` (inventory/order/price/payment) — остальное доступно только через Traefik.

### 13.2 Инфраструктура

```yaml
  redis:
    image: redis:7
    ports: ["6379:6379"]

  rabbitmq:
    image: rabbitmq:3-management
    ports:
      - "5672:5672"      # AMQP
      - "15672:15672"    # UI

  gateway:
    image: traefik:v3
    ports: ["8080:8080"]
    volumes:
      - ../infra/traefik/traefik.yml:/etc/traefik/traefik.yml
      - ../infra/traefik/rules.yml:/etc/traefik/rules.yml
      - /var/run/docker.sock:/var/run/docker.sock:ro
```

Traefik — файловый провайдер: роутеры описаны в `infra/traefik/rules.yml`, а не только в label'ах. Мидлвари `cors@file` и `ratelimit@file` вешаются на REST-роутеры (включая `/broadcasting/auth`); на WS-хендшейк CORS не действует, `Origin` проверяет сам Reverb.

### 13.3 Бизнес-сервис (паттерн повторяется)

```yaml
  order-nginx:
    build: { context: .., dockerfile: docker/dockerfile, target: nginx,
             args: { SERVICE_NAME: order-service } }
    depends_on: [order-fpm]
    labels:
      - "traefik.http.routers.order.rule=PathPrefix(`/api/v1/order`)"
      - "traefik.http.routers.order.middlewares=cors@file,ratelimit@file"
    ports: ["8002:80"]                       # отладочный, минуя Traefik

  order-fpm:
    build: { context: .., dockerfile: docker/dockerfile, target: runtime,
             args: { SERVICE_NAME: order-service } }
    command: ["php-fpm"]
    environment: &order-env
      APP_ENV: production
      DB_CONNECTION: sqlite
      QUEUE_CONNECTION: database
      RABBITMQ_HOST: rabbitmq
    networks:
      default: { aliases: [order-service_fpm] }   # по этому имени ходят другие контейнеры
    volumes:
      - order-db:/var/www/html/database           # sqlite-файл
    healthcheck: { test: ["CMD", "php", "artisan", "about"], interval: 30s }

  order-cli:                                  # консьюмеры под supervisord
    build: { context: .., dockerfile: docker/dockerfile, target: runtime,
             args: { SERVICE_NAME: order-service } }
    command: ["supervisord", "-c", "/etc/supervisord.conf"]
    environment:
      <<: *order-env
      RUN_MODE: cli
      CONSUME_NAME: events:consume-saga       # что слушать; у billing — events:consume-billing
      CONSUME_DLQ_COMMAND: events:consume-dlq
    depends_on: [redis, rabbitmq, order-fpm]
    volumes:
      - order-db:/var/www/html/database
```

Общее у всех: sqlite в именованном volume `<svc>-db`, `healthcheck` через `php artisan about`, алиас `<svc>_fpm` (подчёркивание — DNS-имена Docker не любят дефис в таком виде), `depends_on` на `redis`/`rabbitmq` без `service_healthy` (консьюмер сам переподключается с backoff).

### 13.4 ws-gateway — четыре контейнера

```yaml
  # ── WebSocket: Laravel Reverb, одна реплика ─────────────
  # nginx/fpm/reverb/cli — один и тот же образ (docker/dockerfile,
  # target: nginx | runtime) с SERVICE_NAME=ws-gateway и разными командами.
  ws-gateway-nginx:                 # /broadcasting/auth → fpm
    build: { context: .., dockerfile: docker/dockerfile, target: nginx,
             args: { SERVICE_NAME: ws-gateway } }
    depends_on: [ws-gateway-fpm]
    labels:
      - "traefik.http.routers.ws-auth.rule=Path(`/broadcasting/auth`)"
      - "traefik.http.routers.ws-auth.middlewares=cors@file,ratelimit@file"

  ws-gateway-fpm:                   # guard + HMAC-подпись канала
    build: { context: .., dockerfile: docker/dockerfile, target: runtime,
             args: { SERVICE_NAME: ws-gateway } }
    command: ["php-fpm"]
    environment: &ws-gateway-env
      BROADCAST_CONNECTION: reverb
      REVERB_APP_ID: 1
      REVERB_APP_KEY: 1
      REVERB_APP_SECRET: ${REVERB_APP_SECRET}   # 32 hex, общий с reverb
      REVERB_HOST: ws-gateway-reverb
      REVERB_PORT: "8080"
      JWT_SECRET: ${JWT_SECRET}                 # тот же секрет, что у auth
      QUEUE_CONNECTION: sync
      CACHE_STORE: array
      SESSION_DRIVER: array
    networks:
      default: { aliases: [ws-gateway_fpm] }
    healthcheck: { test: ["CMD", "php", "artisan", "about"], interval: 30s }

  ws-gateway-reverb:                # сам WS-сервер, наружу только через Traefik
    build: { context: .., dockerfile: docker/dockerfile, target: runtime,
             args: { SERVICE_NAME: ws-gateway } }
    command: ["php", "artisan", "reverb:start", "--host=0.0.0.0", "--port=8080"]
    environment: *ws-gateway-env
    labels:
      - "traefik.http.routers.ws-app.rule=PathPrefix(`/app/`)"
      - "traefik.http.services.ws-app.loadbalancer.server.port=8080"

  ws-gateway-cli:                   # relay-консьюмер под supervisord
    build: { context: .., dockerfile: docker/dockerfile, target: runtime,
             args: { SERVICE_NAME: ws-gateway } }
    command: ["supervisord", "-c", "/etc/supervisord-relay.conf"]
    environment:
      <<: *ws-gateway-env
      RUN_MODE: cli
    depends_on:
      rabbitmq: { condition: service_started }
      ws-gateway-fpm: { condition: service_healthy }
```

Одна реплика Reverb — сознательно: вторая без `REVERB_SCALING_ENABLED=true` и общего Redis даст два независимых сервера, и клиент, подключённый к одному, не получит события из другого. Для локального демо это только путает, поэтому `replicas` не задаём. `SESSION_DRIVER`/`CACHE_STORE` — `array`: ws-gateway не хранит состояние, а sqlite-файл в контейнере создаётся свой у каждого, так что и volume ему не нужен.

### 13.5 Тома и сеть

```yaml
volumes:
  inventory-db: {}
  order-db: {}
  price-db: {}
  payment-db: {}
  auth-db: {}
  billing-db: {}
  catalogue-db: {}

networks:
  default:
    name: microservice-net
```

Одна общая bridge-сеть `microservice-net`, внутри — DNS по именам сервисов (`rabbitmq`, `redis`, `order-service_fpm`, `ws-gateway-reverb`). Никаких `depends_on: service_healthy` между бизнес-сервисами: сервис должен переживать недоступность соседа, а не отказываться стартовать.

Фронтенда в compose пока нет — он появится на шаге 9 отдельным контейнером (`frontend`, порт 3000) и будет ходить только в Traefik.

---

## 14. RabbitMQ — топология создаётся консьюмерами

Файла `definitions.json` нет: каждый консьюмер при старте сам объявляет нужный exchange, `dlx`, свою durable-очередь (с `x-dead-letter-exchange: dlx`), биндинги и `q.*-dlq` — метод `Consumer::declareTopology()`. Поэтому topology в коде и в брокере — одно и то же, разъехаться нечему.

```
exchanges (topic): order-events, payment-events, stock-events,
                   billing-events, catalogue-events, dlx

queue              exchange(es) и routing keys
─────────────────────────────────────────────────────────────────────────
q.order-saga       stock-events:   stock.reserved, stock.reservation_failed
                   payment-events: payment.succeeded, payment.failed
q.inventory-stock  order-events:   order.created, order.cancelled
                   payment-events: payment.succeeded
q.payment-saga     order-events:   order.awaiting_payment
q.billing-receipts payment-events: payment.succeeded
q.ws-relay         order-events:   order.created, order.awaiting_payment,
                                   order.paid, order.cancelled, order.failed
                   billing-events: receipt.created
```

- Все очереди и обмены — durable; `q.<svc>-dlq` (`q.order-saga-dlq`, `q.stock-dlq`, `q.payment-saga-dlq`, `q.billing-receipts-dlq`, `q.ws-dlq`) привязываются к `dlx` с ключом `#`.
- Упавшее сообщение консьюмер делает `nack(false, false)` → брокер кладёт его в `dlx` → во все `q.*-dlq` (биндинг `#` ловит любой ключ). Разбирает `events:consume-dlq`.
- **Следствие:** каждая DLQ получает копии падений всех сервисов, а не только своих. Именно поэтому в ws-gateway `consume-dlq` не поднимают — разбирать чужие ошибки внутри ws-сервиса бессмысленно.
- `catalogue-service` консьюмера не имеет: он только публикует (`catalogue.*` → `catalogue-events`) через outbox-релизер.

---

## 15. Мост RabbitMQ → WebSocket (relay)

```
order-events  order.paid
     │
     ▼
q.ws-relay (durable, prefetch=1, x-dead-letter-exchange=dlx)
     │  ws-gateway-cli: php artisan events:consume-relay
     ▼
WSMessageHandler: user_id → канал, event_type → имя события
     │  Broadcast::private('user.7.orders')->as('order.paid')->sendNow()
     ▼
HTTP POST http://ws-gateway-reverb:8080/apps/1/events   (Pusher-протокол)
     │
     ▼
Reverb → сокеты, подписанные на private-user.7.orders
```

Три вещи, которые здесь важны:

- **`sendNow()`, а не `send()`.** `send()` упаковывает доставку в `BroadcastEvent implements ShouldQueue`, и консьюмер отвечает `ack` раньше фактической отправки — при реальной очереди событие теряется, не попадая даже в DLQ. С `sendNow()` публикация в Reverb происходит внутри `handle()`: успех → `ack`, исключение → `nack` → `q.ws-dlq`.
- **Явные биндинги.** На `order-events` — пять ключей (`order.created`, `order.awaiting_payment`, `order.paid`, `order.cancelled`, `order.failed`), на `billing-events` — `receipt.created`. Wildcard нет: новое событие не начнёт литься на клиентов случайно, его сначала надо осознанно добавить и в конфиг, и в маппинг handler'а.
- **Redis не участвует.** Reverb публикует и доставляет сам; Redis Pub/Sub появится только при нескольких репликах Reverb (`REVERB_SCALING_ENABLED=true`), которых сейчас нет.

Идемпотентности на этом участке нет: RabbitMQ даёт at-least-once, значит клиент может получить дубль (например, если `ack` потерялся после успешной отправки). Отсекается на фронте по `event_id`.

---

## 16. Порты и доступ (локально)

| Порт | Что | Как попасть |
|---|---|---|
| `8080` | API Gateway (Traefik) | REST: `localhost:8080/api/v1/...`, WS: `ws://localhost:8080/app/1` |
| `3000` | React SPA | `localhost:3000` (когда появится фронт) |
| `8005` | Mock Bank (API + UI) | `localhost:8005` |
| `6379` | Redis | dev-инструменты, `redis-cli` |
| `5672` / `15672` | RabbitMQ AMQP / UI | UI: `localhost:15672` (guest/guest) |

БД сервисов — sqlite в docker-volume (`<svc>-db`), наружу порт не публикуется; смотреть — `docker compose exec <svc>-fpm sqlite3 database/database.sqlite`.

Reverb (`8080` внутри контейнера) и nginx сервисов наружу не публикуются вообще — только через Traefik.

---

## 17. Как это запускается

```bash
make up        # пересборка образов + запуск всего стека
make seed      # идемпотентный сид БД
make test      # тесты всех сервисов в контейнерах (<svc>-fpm)
make verify    # test → seed → gateway-test (ожидается 11/11)
make ps        # состояние контейнеров
make logs      # логи

make restart SVC=order-service-cli   # перезапустить консьюмер
```

**Фронт (когда появится)** ходит в `http://localhost:8080/api/v1/...` и `ws://localhost:8080/app/1?protocol=7&client=js&version=...`, подпись канала берёт с `POST http://localhost:8080/broadcasting/auth`. Traefik проксирует `/api/v1/*` на nginx сервисов, `/app/` — на `ws-gateway-reverb:8080`, `/broadcasting/auth` — на `ws-gateway-nginx`.

---

## 18. Ключевые правила этой схемы

1. **Каждый сервис — свой контейнер + своя БД** (свой порт, свой init-миграции). Никаких «общих» баз.
2. **Единственная точка входа — Traefik.** Сервисы не публикуются наружу, кроме инфраструктуры для разработки.
3. **Конфигурация через env** (`.env`), никаких захардкоженных строк подключения в коде.
4. **Топология RabbitMQ декларативна** (`definitions.json`) — обмены/очереди/DLQ создаются сами.
5. **Redis и RabbitMQ разделены по ролям:** RabbitMQ — надёжность событий, Redis — корзина, сессии, блокировки, кэш.
6. **ws-gateway — адаптер, а не домен:** relay-консьюмер только маппит событие в канал и отправляет; состояния в БД нет, реплика Reverb одна. Масштабирование — отдельное решение (`REVERB_SCALING_ENABLED` + Redis), не «на всякий случай».
7. **Публикация после коммита:** `DB::afterCommit` + джоба (или outbox в catalogue) — событие не уходит раньше, чем данные видимы в БД.

---

## 19. Реализация по шагам

Статус на текущий момент: ✅ сделано, 🟡 частично / ждёт прогона, ⬜ не начато.

**Вертикальный срез (MVP):**

1. `auth-service` (JWT) + Redis (rate-limit) — ✅ (Symfony 8.1: регистрация/логин/me, opaque refresh с ротацией в Redis, refresh только в httpOnly-cookie, grace-окно 60 с, rate-limit, session-kill; за gateway `/api/v1/auth`, 67 тестов в контейнере)
2. `catalogue-service` + `inventory-service` с outbox — ✅ каталог: CRUD товаров/категорий, фильтры, outbox + `outbox:relay`, `whereNumber`/`whenLoaded`, Docker/gateway-обвязка, 41 тест (127 assertions) зелёный в контейнере; inventory ✅ (без outbox)
3. `order-service` — сага «резерв → оплата → доставка» с компенсациями — ✅
4. `cart-service` на Redis — ✅ (за gateway `/api/v1/cart`, тесты в контейнерах)
5. RabbitMQ: topic-обмены `order/payment/stock/billing/catalogue` — ✅ (общий пакет `company/event-bus`, DLQ, консьюмеры в `-cli` контейнерах)
6. `mock-bank` + `payment-service` — оплата через фейковый банк — ⚠️ оплата есть, возвраты (`payment.refunded`) отложены
7. `billing-service` — чеки по оплаченным заказам — ✅
8. `ws-gateway` на Laravel Reverb + relay — ✅ сервис работает: 4 контейнера (`-nginx`/`-fpm`/`-reverb`/`-cli`), guard на локальной проверке JWT, приватные каналы, relay `q.ws-relay` (5 order-ключей + `receipt.created`), DLQ. Проверено вживую: `/broadcasting/auth` (403 без токена/на чужой канал, 200 + подпись на свой) и полный WS-смоук — подписка с подписью, публикация `order.paid`/`receipt.created` в RabbitMQ, доставка в сокет. Тесты: 41 passed / 77 assertions.
9. React: каталог → корзина → оформление → статус → чек (REST + WS) — ⬜ не начат. Перед ним два обязательных шага из бэклога: (а) идентичность — `user_id` только из JWT-токена в order/cart/billing/payment, чужой ресурс → 404; (б) refresh в httpOnly-cookie (`Path=/api/v1/auth`, `SameSite=Lax`), access — в памяти SPA, grace-окно 60 с на сервере — ✅ сделано в auth-service; осталось CORS с credentials и явным origin. Детали — в `AGENTS.md`, блок «Где живёт токен в браузере».

**Второй итерацией:** pricing/купоны, отзывы, аналитика, рекомендации, админка в реальном времени.
