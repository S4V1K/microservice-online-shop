<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),

    'exchange' => env('RABBITMQ_EXCHANGE', 'order-events'),
    'dlx_exchange' => env('RABBITMQ_DLX', 'dlx'),
    'dlq_queue' => env('RABBITMQ_DLQ', 'q.order-saga-dlq'),

    'queue' => env('RABBITMQ_QUEUE', 'q.order-saga'),
    'routing_keys' => [
        'stock.reservation_failed',
        'stock.reserved',
        'payment.failed',
        'payment.succeeded',
    ],
    'bindings' => [
        'stock-events' => ['stock.reserved', 'stock.reservation_failed'],
        'payment-events' => ['payment.succeeded', 'payment.failed'],
    ],

];
