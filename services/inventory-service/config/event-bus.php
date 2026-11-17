<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),

    // Куда ПУБЛИКОВАТЬ (stock.reserved, stock.reservation_failed)
    'exchange' => env('RABBITMQ_EXCHANGE', 'stock-events'),

    // Что СЛУШАТЬ (основной exchange для Consumer)
    'listen_exchange' => env('RABBITMQ_LISTEN_EXCHANGE', 'order-events'),

    'queue' => env('RABBITMQ_QUEUE', 'q.inventory-stock'),
    'dlx_exchange' => env('RABBITMQ_DLX', 'dlx'),
    'dlq_queue' => env('RABBITMQ_DLQ', 'q.stock-dlq'),

    // Ключи, которые биндим к основному exchange (order-events)
    'routing_keys' => [
        'order.created',
        'order.cancelled',
    ],
    // Дополнительные exchange (как в order-service)
    'bindings' => [
        'payment-events' => ['payment.succeeded'],
    ],
];
