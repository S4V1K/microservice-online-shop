<?php

namespace Company\Jwt;

use Illuminate\Support\ServiceProvider;
use Company\Jwt\Exceptions\InvalidConfigurationException;

class JwtServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/auth-jwt.php', 'auth-jwt');
        $secret = trim((string)config('auth-jwt.secret'));
        if ('' === $secret) {
            throw new InvalidConfigurationException();
        }

        $this->app->singleton(TokenParser::class, function () use ($secret) {
            return new TokenParser(
                $secret,
                config('auth-jwt.issuer'),
                (int) config('auth-jwt.leeway'),
            );
        });
    }

    public function boot(): void {}
}
