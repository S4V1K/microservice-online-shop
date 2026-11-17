<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;

/**
 * Лимитер login_ip — fixed_window 10/мин, ключ по умолчанию IP+метод+путь.
 *
 * Оба слушателя висят на kernel.controller_arguments, но у лимитера приоритет
 * -10000, а у RequestPayloadValueResolver — -10100. Приоритет выше = раньше,
 * поэтому токен тратится ДО валидации тела: и валидный логин, и мусорное тело
 * (422) одинаково жгут слот. Это и есть нужное поведение — флуд мусором
 * не должен обходить лимит.
 */
final class RateLimiterTest extends ApiTestCase
{
    private const LIMIT = 10;

    public function testLoginIsRateLimitedAfterTenAttempts(): void
    {
        $this->register();

        for ($i = 1; $i <= self::LIMIT; ++$i) {
            $this->client->jsonRequest('POST', self::URI_LOGIN, [
                'email' => self::EMAIL,
                'password' => self::PASSWORD,
            ]);

            self::assertResponseStatusCodeSame(200, "попытка {$i} из ".self::LIMIT.' должна пройти');
        }

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $this->assertProblem(429);
        self::assertNotNull($this->client->getResponse()->headers->get('Retry-After'));
    }

    /**
     * Токен тратится до валидации, поэтому мусорные тела лимит тем же счётом.
     */
    public function testInvalidPayloadsConsumeRateLimitTokens(): void
    {
        $this->register();

        for ($i = 1; $i <= self::LIMIT; ++$i) {
            $this->client->jsonRequest('POST', self::URI_LOGIN, [
                'email' => self::EMAIL,
                // пароля нет вовсе → 422 от NotBlank, но слот уже занят
            ]);

            self::assertResponseStatusCodeSame(422, "мусорная попытка {$i} должна давать 422");
        }

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        $this->assertProblem(429);
    }

    /**
     * Счётчик ведётся на IP+метод+путь, поэтому exhaustion логина не задевает
     * остальные эндпоинты: и регистрация, и /me после 429 на логине работают.
     */
    public function testRateLimitIsScopedToLoginEndpoint(): void
    {
        $this->register();
        $login = $this->loginRequest();

        for ($i = 1; $i <= self::LIMIT; ++$i) {
            $this->client->jsonRequest('POST', self::URI_LOGIN, [
                'email' => self::EMAIL,
                'password' => self::PASSWORD,
            ]);
        }

        $this->assertProblem(429);

        $this->client->request('GET', self::URI_ME, server: $this->bearer($login['access_token']));
        self::assertResponseStatusCodeSame(200, 'лимит login не должен действовать на /me');

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200, 'лимит login не должен действовать на /refresh');
    }
}
