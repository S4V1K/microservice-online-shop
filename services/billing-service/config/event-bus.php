<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),

    'exchange' => 'billing-events',
    'dlq_queue' => 'q.billing-receipts-dlq',
    'routing_keys' => [],                    // ← не пишем сюда свой exchange
    'queue' => 'q.billing-receipts',
    'bindings' => ['payment-events' => ['payment.succeeded']],
];
