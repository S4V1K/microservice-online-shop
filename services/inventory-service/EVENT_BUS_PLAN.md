# Полный план: Consumer и следующие шаги

## Текущее состояние (что уже есть)

| Файл | Статус |
|---|---|
| `app/EventBus/EventBus.php` (интерфейс) | готов |
| `app/EventBus/Envelope.php` | есть `make()`/`toArray()`, **нет `fromJson()`** |
| `app/EventBus/AmqpEventBus.php` | готов (publish) |
| `app/EventBus/FakeEventBus.php` | готов |
| `config/event-bus.php` | нет `queue` и `routing_keys` |
| `app/Providers/AppServiceProvider.php` | EventBus привязан, **Consumer ещё нет** |
| `app/Services/StockService.php` | есть `reserve()`, **нет `deduct()`/`release()`** |
| `app/Exceptions/` | нет `AlreadyProcessed` |
| **Consumer, MessageHandler** | не существуют |

---

## Шаг 1. Дописать `Envelope::fromJson()` — обратная сторона `toArray()`

`app/EventBus/Envelope.php`:

```php
public static function fromJson(string $json): self
{
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    return new self(
        eventId:   $data['event_id'],
        eventType: $data['event_type'],
        source:    $data['source'],
        timestamp: $data['timestamp'],
        data:      $data['data'],
    );
}
```

## Шаг 2. Создать `AlreadyProcessed` — маркер «это дубль»

`app/Exceptions/AlreadyProcessed.php`:

```php
<?php

namespace App\Exceptions;

use Exception;

class AlreadyProcessed extends Exception {}
```

## Шаг 3. Создать интерфейс `MessageHandler`

`app/EventBus/MessageHandler.php`:

```php
<?php

namespace App\EventBus;

interface MessageHandler
{
    public function handle(Envelope $envelope): void;
}
```

## Шаг 4. Создать `StockMessageHandler` — диспетчеризация по типу события

`app/EventBus/StockMessageHandler.php`:

```php
<?php

namespace App\EventBus;

use App\Services\StockService;

class StockMessageHandler implements MessageHandler
{
    public function __construct(private readonly StockService $stockService) {}

    public function handle(Envelope $envelope): void
    {
        match ($envelope->eventType) {
            'order.created'     => $this->stockService->reserve($envelope->data),
            'payment.succeeded' => $this->stockService->deduct($envelope->data),
            'order.cancelled'   => $this->stockService->release($envelope->data),
            default => null,
        };
    }
}
```

## Шаг 5. Создать `Consumer` — сердце

`app/EventBus/Consumer.php`. Три метода, которые разбирали:

```php
public function run(): void
{
    $this->declareTopology($this->queue, $this->routingKeys);
    $this->channel->basic_qos(0, 1, 0);

    $this->channel->basic_consume(
        $this->queue,
        '',
        false,           // no_local
        false,           // no_ack = false ← важно! ack вручную
        false,           // exclusive
        false,           // no_wait
        fn (AMQPMessage $message) => $this->handle($message, $this->handler),
    );

    while ($this->channel->is_consuming()) {
        $this->channel->wait();
    }
}

private function declareTopology(string $queue, array $routingKeys): void
{
    // exchange_declare + queue_declare (с DLX) + queue_bind по ключам
}

private function handle(AMQPMessage $message, MessageHandler $handler): void
{
    try {
        $envelope = Envelope::fromJson($message->getBody());
        $handler->handle($envelope);
        $message->ack();
    } catch (AlreadyProcessed $e) {
        $message->ack();
    } catch (Throwable $e) {
        $message->nack(false, false);
    }
}
```

## Шаг 6. Конфиг + привязка

`config/event-bus.php` — добавить:

```php
'queue' => env('RABBITMQ_QUEUE', 'q.inventory-stock'),
'routing_keys' => [
    'order.created',
    'payment.succeeded',
    'order.cancelled',
],
```

`AppServiceProvider` — зарегистрировать Consumer и его зависимости:

```php
$this->app->bind(MessageHandler::class, StockMessageHandler::class);

$this->app->singleton(Consumer::class, fn () => new Consumer(
    app(AMQPStreamConnection::class),
    config('event-bus.exchange'),
    config('event-bus.queue'),
    config('event-bus.routing_keys'),
    app(MessageHandler::class),
));
```

## Шаг 7. Добавить методы `deduct()` и `release()` в StockService

Пока их нет — `StockMessageHandler` упадёт на событиях `payment.succeeded`/`order.cancelled`. Плюс исправить баги в `reserve()`:
- `Cache::lock(...)->get()` — блокировка реально захватывается;
- `release()` в `finally` — сработает при исключении;
- `AlreadyProcessed` вместо raw `QueryException` в консьюмере.

## Шаг 8. Команда запуска воркера

Без неё Consumer не запустить из CLI. `app/Console/Commands/ConsumeStockEvents.php`:

```php
class ConsumeStockEvents extends Command
{
    protected $signature = 'events:consume-stock';
    protected $description = 'Слушает события заказов из RabbitMQ';

    public function handle(): int
    {
        app(Consumer::class)->run();

        return self::SUCCESS;
    }
}
```

Запуск: `php artisan events:consume-stock`

---

## Что дальше (после Consumer)

1. **Идемпотентность в `deduct()`/`release()`** — там проверка по текущему статусу резерва (`DEDUCTED`/`RELEASED`), а не по существованию.
2. **`StockReservedJob`** — решить, что он делает: сейчас `handle()` пустой и диспатчится с `[]`. Если это «оповещение о резерве» → публиковать `Envelope` через `EventBus` в `stock-events`.
3. **Reconnect** — обработка падения брокера (`wait()` бросает исключение) и переподключение.
4. **Dead-letter обработка** — воркер для DLQ или хотя бы разбор вручную.
5. **Тесты** — `tests/Unit` для `Envelope::fromJson()`, `StockMessageHandler`, `Consumer` (с Fake-каналом).
6. **Общая миграция** `(order_id, product_id)` unique — страховка от дублей.

---

## Стоимость сессии по моделям (справка)

Токены текущей сессии: input 1.94M, output 0.385M, reasoning 0.436M, cache read 73.19M.

| Модель | Итого за сессию |
|---|---|
| DeepSeek V4 Pro | ≈ $1.8 |
| DeepSeek V4 Flash | ≈ $0.7 |
| GPT 5.6 Luna | ≈ $3.3 |
| Qwen3.7 Plus | ≈ $6.0 |
| Qwen3.6 Plus | ≈ $8.3 |
| Kimi K2.7 Code | ≈ $19.0 |
| Grok 4.5 | ≈ $30.8 |
| Kimi K3 | ≈ $40.1 |
