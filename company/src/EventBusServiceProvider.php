<?php

namespace Company\EventBus;

use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Connection\AMQPStreamConnection;

class EventBusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/event-bus.php', 'event-bus');

        $this->app->bind(AMQPStreamConnection::class, function () {
            return new AMQPStreamConnection(
                config('event-bus.host'),
                config('event-bus.port'),
                config('event-bus.user'),
                config('event-bus.password'),
            );
        });

        $this->app->bind(EventBus::class, function () {
            return config('event-bus.driver') === 'fake'
                ? new FakeEventBus
                : new AmqpEventBus(app(AMQPStreamConnection::class), config('event-bus.exchange'));
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/event-bus.php' => config_path('event-bus.php'),
        ], 'event-bus');
    }
}
