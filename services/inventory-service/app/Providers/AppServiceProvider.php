<?php

namespace App\Providers;

use App\Consumer\StockMessageHandler;
use Company\Consumer\Consumer;
use Company\Consumer\MessageHandler;
use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Connection\AMQPStreamConnection;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MessageHandler::class, StockMessageHandler::class);

        $this->app->singleton(Consumer::class, function () {
            $consumer = new Consumer(
                app(AMQPStreamConnection::class),
                config('event-bus.listen_exchange'),
                config('event-bus.queue'),
                config('event-bus.routing_keys'),
                app(MessageHandler::class),
            );

            foreach (config('event-bus.bindings', []) as $exchange => $keys) {
                $consumer->addBinding($exchange, $keys);
            }

            return $consumer;
        });

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
