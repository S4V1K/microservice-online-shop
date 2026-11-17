<?php

namespace Company\EventBus;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class AmqpEventBus implements EventBus
{
    private ?AMQPChannel $channel;

    public function __construct(
        private readonly AMQPStreamConnection $connection,
        private readonly string $exchange,
    ) {
        $this->channel = $connection->channel();
        $this->channel->exchange_declare($exchange, 'topic', false, true, false);
    }

    public function publish(Envelope $envelope): void
    {
        $message = new AMQPMessage(json_encode($envelope->toArray()), [
            'content_type' => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'message_id' => $envelope->eventId,
        ]);

        $this->channel->basic_publish($message, $this->exchange, $envelope->eventType);
    }
}
