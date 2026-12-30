# Микросервисы

Статус на текущий момент: реализованные сервисы + запланированные из целевой архитектуры (README §2, §19).

## Реализовано (живут в `services/`, поднимаются из docker-compose)

| Микросервис | За что отвечает | Статус / особенности |
|---|---|---|
| **inventory-service** | остатки на складе, резерв, списание | ✅ резерв/списание/освобождение, протухание резервов |
| **catalogue-service** | товары, категории | ✅ CRUD, фильтры, outbox + `outbox:relay`, 41 тест (127 assertions) зелёный в контейнере |
| **cart-service** | корзина пользователя (Redis) | ✅ за gateway `/api/v1/cart`; TTL 30 дней, лимит 99; PATCH — абсолютное кол-во |
| **order-service** | заказы, оркестратор саги | ✅ сага «резерв → оплата → чек» с компенсациями |
| **payment-service** | оплата через mock-bank | ⚠️ оплата есть; возвраты (`payment.refunded`) отложены |
| **billing-service** | чеки по оплаченным заказам | ✅ REST + PDF, идемпотентность |
| **price-service** | цены | ✅ базовые цены |
| **mock-bank** | фейковый банк (Python/FastAPI) | ✅ :8005; не трогаем без явной задачи |
| **auth-service** | пользователи, сессии, JWT | ✅ регистрация/логин/me, refresh-ротация в Redis (sha256-at-rest), refresh только в httpOnly-cookie, grace-окно 60 с, rate-limit; Symfony 8.1, 67 тестов |
| **ws-gateway** | WebSocket-соединения, live-события | ✅ Laravel Reverb, приватные каналы `user.{id}.orders`/`receipts`, relay `q.ws-relay`; WS-смоук пройден; 41 тест (77 assertions) зелёный |

## Запланировано (из целевой архитектуры, ещё не реализовано)

| Микросервис | За что будет отвечать |
|---|---|
| **shipping-service** | доставка, статусы, трекинг |
| **review-service** | отзывы и рейтинги |
| **analytics-service** | read-модель продаж, дашборды |
| **notification-service** | email/SMS/пуши, уведомления |

## Запланировано: фронтенд (шаг 9)

Отдельного сервиса не будет — SPA (React) + Traefik. Перед стартом два предусловия:

- **идентичность** — `user_id` берётся только из JWT в каждом Laravel-сервисе (middleware + `Company\Jwt\TokenParser`), клиентский `user_id` игнорируется, чужой ресурс → 404;
- **refresh в httpOnly-cookie** — access-токен живёт только в памяти SPA, refresh уезжает в cookie `Path=/api/v1/auth; HttpOnly; SameSite=Lax` (без `Domain`, `Secure` в prod), из тела ответа `login`/`refresh` убирается, на сервере — grace-окно 60 с на погашенный refresh — ✅ сделано в auth-service; в Traefik остался CORS с `allowCredentials` и явным origin SPA (dev `http://localhost:5173`, prod `https://app.<domain>`).

## Инфраструктура

- Gateway (Traefik v3) на :8080, роуты из `infra/traefik/rules.yml`.
- ws-gateway — Laravel Reverb: `/broadcasting/auth` → nginx/fpm, `/app/` → reverb:8080 (внутри сети), relay-консьюмер в `-cli`.
- Redis :6379, RabbitMQ :5672/:15672, сеть `microservice-net`.
- Общий пакет `company/event-bus` (path-репозиторий) — транспорт событий во всех сервисах.
- Все тесты прогоняются в контейнерах (`make test`), см. корневой `AGENTS.md`.