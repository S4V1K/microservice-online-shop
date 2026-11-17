<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected const URI_REGISTER = '/api/v1/auth/register';
    protected const URI_LOGIN = '/api/v1/auth/login';
    protected const URI_ME = '/api/v1/auth/me';
    protected const URI_REFRESH = '/api/v1/auth/refresh';
    protected const URI_LOGOUT = '/api/v1/auth/logout';

    protected const EMAIL = 'test@example.com';
    protected const PASSWORD = 'Str0ng!passw0rd';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

        $this->clearRedis();
    }

    /**
     * Redis живёт вне ядра и переживает пересоздание Kernel между тестами, а sqlite — нет.
     * Без чистки два счётчика бьются об общую Redis:
     *
     *  - cache.rate_limiter: ключ по умолчанию — IP+метод+путь, у всех тестов он одинаковый.
     *    Лимит 10/мин, поэтому десятый вызов логина вернёт 429 уже в постороннем тесте, и
     *    падение будет выглядеть как поломка логики, а не лимитера. Между прогонами счётчик
     *    тоже не обнуляется — падать может «внезапно», на пустом месте.
     *
     *  - cache.auth_refresh: пользователи нумеруются с единицы в каждом тесте, поэтому
     *    ключ refresh.user.1 от прошлого теста по формату неотличим от настоящей сессии.
     */
    protected function clearRedis(): void
    {
        foreach (['cache.auth_refresh', 'cache.rate_limiter'] as $poolId) {
            /** @var CacheItemPoolInterface $pool */
            $pool = static::getContainer()->get($poolId);
            $pool->clear();
        }
    }

    protected function refreshPool(): CacheItemPoolInterface
    {
        /** @var CacheItemPoolInterface $pool */
        $pool = static::getContainer()->get('cache.auth_refresh');

        return $pool;
    }

    protected function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }

    /**
     * Тело ошибки в проде — Problem Details (RFC 7807). Обязательные ключи всегда
     * четыре, у ошибок валидации сверху добавляется violations. Пользовательские
     * сообщения исключений сюда не попадают: ProblemNormalizer в не-debug режиме
     * подставляет стандартный текст статуса.
     */
    protected function assertProblem(int $status): void
    {
        self::assertResponseStatusCodeSame($status);

        $body = $this->json();
        self::assertSame($status, $body['status']);
        self::assertNotSame('', $body['detail']);
        self::assertSame(
            [],
            array_diff(array_keys($body), ['type', 'title', 'status', 'detail', 'violations']),
            'в теле ошибки появились неожиданные ключи'
        );
    }

    protected function register(
        ?string $email = null,
        ?string $password = null,
        string $name = 'Test User',
    ): array {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => $name,
            'email' => $email ?? self::EMAIL,
            'password' => $password ?? self::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(201, 'регистрация в фикстуре не удалась');

        return $this->json();
    }

    /**
     * Полный ответ логина: обе пары токенов, а не только access.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, user: array}
     */
    protected function loginRequest(?string $email = null, ?string $password = null): array
    {
        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => $email ?? self::EMAIL,
            'password' => $password ?? self::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(200, 'логин в фикстуре не удалась');

        return $this->json();
    }

    protected function bearer(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
    }

    /**
     * Остаточный TTL ключа сессии в Redis, в секундах.
     *
     * Через PSR-6 его не получить: RedisAdapter не кладёт metadata['expiry'],
     * если у элемента нет тегов, поэтому читаем TTL самой записи.
     */
    protected function sessionTtl(int $userId, string $refreshToken): int
    {
        $server = $_SERVER['REDIS_URL'] ?? $_ENV['REDIS_URL'] ?? null;
        self::assertNotNull($server, 'REDIS_URL не задан');

        $redis = new \Predis\Client($server);

        try {
            $hash = hash('sha256', $refreshToken);
            $keys = [];

            foreach ($redis->keys('*refresh.user.' . $userId) as $key) {
                if (str_contains((string) $redis->get($key), $hash)) {
                    $keys[] = $key;
                }
            }

            self::assertCount(1, $keys, 'ключ сессии в Redis не один');

            return $redis->ttl($keys[0]);
        } finally {
            $redis->disconnect();
        }
    }

    protected function json(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
