<?php

namespace App\Providers;

use App\Consumer\WSMessageHandler;
use Company\Consumer\Consumer;
use Company\Consumer\MessageHandler;
use Company\Jwt\Exceptions\InvalidTokenException;
use Company\Jwt\TokenParser;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Connection\AMQPStreamConnection;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MessageHandler::class, WSMessageHandler::class);

        $this->app->singleton(Consumer::class, function () {
            $consumer = new Consumer(
                app(AMQPStreamConnection::class),
                config('event-bus.exchange'),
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
        Auth::viaRequest('jwt-auth', function (Request $request) {
            $token = $request->bearerToken();

            if (trim((string) $token) === '') {
                return null;
            }

            try {
                $id = app(TokenParser::class)->userId($token);
            } catch (InvalidTokenException) {
                return null;
            }

            return new GenericUser(['id' => $id]);
        });
    }
}
