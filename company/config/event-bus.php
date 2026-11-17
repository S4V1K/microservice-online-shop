<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbit'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'exchange' => env('RABBITMQ_EXCHANGE', 'stock-events'),
    'dlx_exchange' => env('RABBITMQ_DLX', 'dlx'),
    'dlq_queue' => env('RABBITMQ_DLQ', 'q.stock-dlq'),
    'queue' => env('RABBITMQ_QUEUE', 'q.inventory-stock'),
    'routing_keys' => [
        'order.created',
        'payment.succeeded',
        'order.cancelled',
    ],
];
