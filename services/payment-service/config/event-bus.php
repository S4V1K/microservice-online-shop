<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),

    'exchange' => env('RABBITMQ_EXCHANGE', 'payment-events'),
    'dlx_exchange' => env('RABBITMQ_DLX', 'dlx'),
    'dlq_queue' => env('RABBITMQ_DLQ', 'q.payment-saga-dlq'),

    'routing_keys' => [],

    'queue' => env('PAYMENT_SAGA', 'q.payment-saga'),
    'bindings' => [
        'order-events' => ['order.awaiting_payment'],
    ],
];
