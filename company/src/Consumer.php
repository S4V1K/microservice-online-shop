<?php

namespace Company\Consumer;

use Company\EventBus\Envelope;
use Company\EventBus\Exceptions\AlreadyProcessed;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Throwable;

class Consumer
{
    private ?AMQPChannel $channel;
    private int $wait = 1;

    /**
     * Дополнительные связи: exchange => [routing_keys, ...].
     * Очередь $this->queue биндится ко всем ним (мульти-exchange консьюмер).
     */
    private array $bindings = [];

    public function __construct(
        private AMQPStreamConnection $connection,
        private string $exchange,
        private readonly string $queue,
        private readonly array $routingKeys,
        private MessageHandler $handler,
    ) {}

    /**
     * Привязать очередь к дополнительному exchange (backward-compatible,
     * существующая привязка к $exchange не затрагивается).
     */
    public function addBinding(string $exchange, array $routingKeys): void
    {
        $this->bindings[$exchange] = $routingKeys;
    }

    public function consume(): void
    {
        while (true) {
            try {
                if ($this->channel === null || !$this->channel?->is_open()) {
                    $this->connect();
                }

                $this->channel->wait();
            } catch (Throwable $e) {
                logger()->warning('event', [
                    'queue' => $this->queue,
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'retry_in' => $this->wait,
                ]);

                $this->channel = null;
                $this->wait = $this->wait >= 30 ? 30 : $this->wait * 2;
                sleep($this->wait);

                continue;
            }
        }
    }

    private function connect(): void
    {
        if (!$this->connection->isConnected()) {
            $this->connection = app(AMQPStreamConnection::class);
        }

        $this->channel = $this->connection->channel();

        $this->declareTopology();
        $this->channel->basic_qos(null, 1, null);

        $this->channel->basic_consume(
            $this->queue,
            '',
            false,
            false,
            false,
            false,
            function (AMQPMessage $message) {
                $this->handle($message, $this->handler);
            },
        );

        $this->wait = 1;
    }

    private function handle(AMQPMessage $message, MessageHandler $handler): void
    {
        try {
            $envelope = Envelope::fromJson($message->getBody());
            $handler->handle($envelope);
            $message->ack();
        } catch (AlreadyProcessed) {
            $message->ack();
        } catch (Throwable) {
            $message->nack(false, false);
        }
    }

    private function declareTopology(): void
    {
        $this->channel->exchange_declare($this->exchange, 'topic', false, true, false);
        $this->channel->exchange_declare(config('event-bus.dlx_exchange', 'dlx'), 'topic', false, true, false);

        $this->channel->queue_declare(
            $this->queue,
            false,     // passive
            true,      // durable
            false,     // exclusive
            false,     // auto_delete
            false,     // no_wait
            new AMQPTable([
                'x-dead-letter-exchange' => config('event-bus.dlx_exchange', 'dlx'),   // ← DLQ при nack
            ]),
        );

        foreach ($this->routingKeys as $key) {
            $this->channel->queue_bind($this->queue, $this->exchange, $key);
        }

        foreach ($this->bindings as $exchange => $keys) {
            $this->channel->exchange_declare($exchange, 'topic', false, true, false);

            foreach ($keys as $key) {
                $this->channel->queue_bind($this->queue, $exchange, $key);
            }
        }

        $this->channel->queue_declare(
            config('event-bus.dlq_queue'),
            false,     // passive
            true,      // durable
            false,     // exclusive
            false,     // auto_delete
            false,     // no_wait
        );

        $this->channel->queue_bind(
            config('event-bus.dlq_queue', 'dlx'),
            config('event-bus.dlx_exchange', 'dlx'),
            '#',       // любые routing key — собираем все упавшие
        );
    }
}

