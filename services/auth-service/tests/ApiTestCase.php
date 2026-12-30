<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Predis\Client;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

abstract class ApiTestCase extends WebTestCase
{
    protected const URI_REGISTER = '/api/v1/auth/register';

    protected const URI_LOGIN = '/api/v1/auth/login';

    protected const URI_ME = '/api/v1/auth/me';

    protected const URI_REFRESH = '/api/v1/auth/refresh';

    protected const URI_LOGOUT = '/api/v1/auth/logout';

    protected const EMAIL = 'test@example.com';

    protected const PASSWORD = 'Str0ng!passw0rd';

    protected const REFRESH_COOKIE = 'refresh_token';

    protected const REFRESH_COOKIE_PATH = '/api/v1/auth';

    protected const REFRESH_TTL = 2592000; // 30 дней

    protected const GRACE_TTL = 60;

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
     * Тело ответа логина + refresh-токен из Set-Cookie: в JSON его больше нет.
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

        $body = $this->json();
        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie, 'логин не выставил refresh-cookie');
        self::assertNotEmpty($cookie->getValue(), 'refresh-cookie пустая');
        $body['refresh_token'] = (string) $cookie->getValue();

        return $body;
    }

    protected function bearer(string $token): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$token];
    }

    protected function responseCookie(string $name): ?HttpCookie
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }

    protected function responseRefreshCookie(): ?HttpCookie
    {
        return $this->responseCookie(self::REFRESH_COOKIE);
    }

    protected function setRefreshCookie(string $token): void
    {
        $this->client->getCookieJar()->set(new BrowserCookie(
            name: self::REFRESH_COOKIE,
            value: $token,
            expires: null,
            path: self::REFRESH_COOKIE_PATH,
            domain: 'localhost',
        ));
    }

    protected function clearRefreshCookie(): void
    {
        $this->client->getCookieJar()->expire(self::REFRESH_COOKIE, self::REFRESH_COOKIE_PATH);
    }

    protected function assertIssuedRefreshCookie(HttpCookie $cookie, string $token): void
    {
        self::assertSame(self::REFRESH_COOKIE, $cookie->getName());
        self::assertSame($token, $cookie->getValue());
        self::assertSame(self::REFRESH_COOKIE_PATH, $cookie->getPath());
        self::assertNull($cookie->getDomain(), 'cookie должна быть host-only, без Domain');
        self::assertFalse($cookie->isSecure(), 'в тестах COOKIE_SECURE=0');
        self::assertTrue($cookie->isHttpOnly());
        self::assertFalse($cookie->isRaw());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertFalse($cookie->isCleared());
        self::assertEqualsWithDelta(time() + self::REFRESH_TTL, $cookie->getExpiresTime(), 10);
    }

    protected function assertClearedRefreshCookie(HttpCookie $cookie): void
    {
        self::assertSame(self::REFRESH_COOKIE, $cookie->getName());
        self::assertSame(self::REFRESH_COOKIE_PATH, $cookie->getPath());
        self::assertNull($cookie->getDomain(), 'cookie должна быть host-only, без Domain');
        self::assertFalse($cookie->isSecure(), 'в тестах COOKIE_SECURE=0');
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertTrue($cookie->isCleared(), 'logout должен очистить cookie');
        self::assertLessThanOrEqual(time(), $cookie->getExpiresTime());
    }

    /**
     * Остаточный TTL ключа сессии в Redis, в секундах.
     *
     * Через PSR-6 его не получить: RedisAdapter не кладёт metadata['expiry'],
     * если у элемента нет тегов, поэтому читаем TTL самой записи.
     */
    protected function sessionTtl(int $userId, string $refreshToken): int
    {
        return $this->tokenKeyTtl('refresh.user.', $userId, $refreshToken);
    }

    protected function graceKeyTtl(int $userId, string $refreshToken): int
    {
        return $this->tokenKeyTtl('refresh.grace.user.', $userId, $refreshToken);
    }

    private function tokenKeyTtl(string $keyPrefix, int $userId, string $refreshToken): int
    {
        $server = $_SERVER['REDIS_URL'] ?? $_ENV['REDIS_URL'] ?? null;
        self::assertNotNull($server, 'REDIS_URL не задан');

        $redis = new Client($server);

        try {
            $hash = hash('sha256', $refreshToken);
            $keys = [];

            foreach ($redis->keys('*'.$keyPrefix.$userId) as $key) {
                if (str_contains((string) $redis->get($key), $hash)) {
                    $keys[] = $key;
                }
            }

            self::assertCount(1, $keys, 'ключ '.$keyPrefix.$userId.' в Redis не один');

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
