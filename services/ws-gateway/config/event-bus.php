<?php

return [
    'driver' => env('EVENT_BUS_DRIVER', 'amqp'),
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),

    'exchange' => env('RABBITMQ_EXCHANGE', 'order-events'),
    'dlx_exchange' => env('RABBITMQ_DLX', 'dlx'),
    'dlq_queue' => env('RABBITMQ_DLQ', 'q.ws-dlq'),

    'queue' => env('RABBITMQ_QUEUE', 'q.ws-relay'),
    'routing_keys' => [
        'order.created',
        'order.awaiting_payment',
        'order.paid',
        'order.cancelled',
        'order.failed',
    ],
    'bindings' => [
        'billing-events' => ['receipt.created'],
    ],
];
