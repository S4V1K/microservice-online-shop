<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Сессия — это один ключ refresh.user.{id} в Redis, внутри которого лежит
 * список sha256-хешей активных refresh-токенов. Ротация убирает старый хеш
 * и добавляет новый в тот же список; повторная выдача старого токена (replay)
 * читается как «его уже украли» — удаляется весь ключ, то есть гибнут все
 * сессии пользователя.
 */
final class SessionControllerTest extends ApiTestCase
{
    private const REFRESH_TTL = 2592000; // 30 дней

    /* ---------------------------------------------------------------------
     |  POST /api/v1/auth/refresh
     | ------------------------------------------------------------------ */

    public function testRefreshReturnsNewTokenPair(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);

        self::assertResponseStatusCodeSame(200);

        $body = $this->json();
        self::assertSame(
            ['access_token', 'refresh_token', 'token_type', 'expires_in', 'user'],
            array_keys($body)
        );
        self::assertSame('Bearer', $body['token_type']);
        self::assertSame(3600, $body['expires_in']);
        self::assertSame($login['user']['id'], $body['user']['id']);
        self::assertNotSame($login['refresh_token'], $body['refresh_token'], 'refresh не ротировался');
        self::assertMatchesRegularExpression('/^\d+\.[A-Za-z0-9_-]{43}$/', $body['refresh_token']);

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', $headers->get('Cache-Control'));
        self::assertSame('no-cache', $headers->get('Pragma'));
    }

    public function testRefreshNewAccessTokenIsAcceptedByMe(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        $refreshed = $this->json();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($refreshed['access_token']));

        self::assertResponseStatusCodeSame(200);
        self::assertSame($login['user']['id'], $this->json()['user']['id']);
    }

    public function testRefreshRotatesHashInsideSingleKey(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        $refreshed = $this->json();

        $item = $this->refreshPool()->getItem('refresh.user.' . $login['user']['id']);
        self::assertTrue($item->isHit());
        self::assertSame(
            [hash('sha256', $refreshed['refresh_token'])],
            array_keys($item->get()),
            'старый хеш должен уйти, новый прийти, счётчик — остаться одним ключом'
        );
        self::assertStringNotContainsString($refreshed['refresh_token'], serialize($item->get()));
    }

    public function testRefreshIssueThirtyDayTtlOnRotation(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200);

        $ttl = $this->sessionTtl($login['user']['id'], $this->json()['refresh_token']);
        self::assertEqualsWithDelta(self::REFRESH_TTL, $ttl, 60, 'TTL после ротации не 30 дней');
    }

    public function testRefreshRejectsRotatedOldToken(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200);

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);

        $this->assertProblem(401);
    }

    /**
     * Самое важное: повторная выдача старого токена обязана убить и тот, что
     * выдан взамен. Иначе украдший копию успеет «обновиться» после жертвы.
     */
    public function testRefreshReplayOfOldTokenKillsNewestSession(): void
    {
        $this->register();
        $login = $this->loginRequest();

        // первый цикл: t0 -> t1
        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(200);
        $t1 = $this->json()['refresh_token'];

        // второй цикл: t1 -> t2, копия t0 у вора устарела
        $this->client->jsonRequest('POST', self::URI_REFRESH, ['refresh_token' => $t1]);
        self::assertResponseStatusCodeSame(200);
        $t2 = $this->json()['refresh_token'];

        // вор предъявляет старую копию
        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        $this->assertProblem(401);

        // самый свежий токен жертвы теперь тоже мёртв
        $this->client->jsonRequest('POST', self::URI_REFRESH, ['refresh_token' => $t2]);
        $this->assertProblem(401);

        self::assertFalse(
            $this->refreshPool()->getItem('refresh.user.' . $login['user']['id'])->isHit(),
            'после replay ключ сессии должен быть удалён целиком'
        );
    }

    #[DataProvider('provideMalformedRefreshTokens')]
    public function testRefreshRejectsMalformedToken(string $token): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, ['refresh_token' => $token]);

        $this->assertProblem(401);
    }

    public static function provideMalformedRefreshTokens(): iterable
    {
        yield 'не точка' => ['abcdef'];
        yield 'только id' => ['42'];
        yield 'пустой хвост' => ['42.'];
        yield 'пустой id' => ['.abc'];
        yield 'три сегмента' => ['1.2.3'];
        yield 'id не цифры' => ['user.abc'];
        yield 'jwt вместо refresh' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig'];
        yield 'слишком длинный мусор' => [str_repeat('a', 120)];
    }

    public function testRefreshRejectsTokenOfUnknownUser(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => '999999.' . str_repeat('a', 43),
        ]);

        $this->assertProblem(401);
    }

    public function testRefreshRejectsTokenOfDeletedUserAndWipesSession(): void
    {
        $user = $this->register()['user'];
        $login = $this->loginRequest();

        $em = $this->entityManager();
        $user = $em->getRepository(User::class)->find($user['id']);
        $em->remove($user);
        $em->flush();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);

        $this->assertProblem(401);
        self::assertFalse(
            $this->refreshPool()->getItem('refresh.user.' . $login['user']['id'])->isHit(),
            'сессия удалённого пользователя должна быть вычищена из Redis'
        );
    }

    public function testRefreshRequiresTokenInBodyNotInBearerHeader(): void
    {
        $this->register();
        $login = $this->loginRequest();

        // BearerTokenResolver на /refresh не назначен: токен в заголовке игнорируется
        $this->client->jsonRequest(
            'POST',
            self::URI_REFRESH,
            [],
            server: $this->bearer($login['refresh_token']),
        );

        $this->assertProblem(422);
    }

    public function testRefreshRejectsMissingToken(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, []);

        $this->assertProblem(422);
    }

    public function testRefreshRejectsNonStringToken(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, ['refresh_token' => 123]);

        $this->assertProblem(422);
    }

    public function testRefreshRejectsOverlongToken(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => str_repeat('a', 129),
        ]);

        $this->assertProblem(422);
    }

    public function testMeRejectsRefreshTokenUsedAsBearer(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($login['refresh_token']));

        $this->assertProblem(401);
    }

    /* ---------------------------------------------------------------------
     |  POST /api/v1/auth/logout
     | ------------------------------------------------------------------ */

    public function testLogoutReturnsNoContentAndKillsSession(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_LOGOUT, [
            'refresh_token' => $login['refresh_token'],
        ]);

        self::assertResponseStatusCodeSame(204);
        self::assertEmpty($this->client->getResponse()->getContent(), '204 не должен иметь тела');

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', $headers->get('Cache-Control'));
        self::assertSame('no-cache', $headers->get('Pragma'));

        self::assertFalse(
            $this->refreshPool()->getItem('refresh.user.' . $login['user']['id'])->isHit(),
            'logout не удалил ключ сессии'
        );

        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $login['refresh_token'],
        ]);
        $this->assertProblem(401);
    }

    public function testLogoutNeedsNoBearerHeader(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_LOGOUT, [
            'refresh_token' => $login['refresh_token'],
        ]);

        self::assertFalse(
            $this->client->getRequest()->headers->has('Authorization'),
            'тест бессмысленен: клиент отправил Authorization'
        );
        self::assertResponseStatusCodeSame(204);
    }

    public function testLogoutKillsEverySessionOfUser(): void
    {
        $this->register();
        $first = $this->loginRequest();
        $second = $this->loginRequest();

        // два логина — один ключ, два хеша
        $item = $this->refreshPool()->getItem('refresh.user.' . $first['user']['id']);
        self::assertCount(2, $item->get(), 'два логина должны жить в одном ключе');

        $this->client->jsonRequest('POST', self::URI_LOGOUT, [
            'refresh_token' => $first['refresh_token'],
        ]);
        self::assertResponseStatusCodeSame(204);

        // logout вычищает ключ целиком, а не один хеш
        $this->client->jsonRequest('POST', self::URI_REFRESH, [
            'refresh_token' => $second['refresh_token'],
        ]);
        $this->assertProblem(401);
    }

    #[DataProvider('provideIdempotentLogoutTokens')]
    public function testLogoutIsIdempotentForGarbageToken(string $token): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_LOGOUT, ['refresh_token' => $token]);

        self::assertResponseStatusCodeSame(204);
        self::assertEmpty($this->client->getResponse()->getContent());
    }

    public static function provideIdempotentLogoutTokens(): iterable
    {
        yield 'мусор без точки' => ['totally-broken'];
        yield 'мусор с точкой' => ['12.34'];
        yield 'jwt' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig'];
        yield 'неизвестный, но корректный' => ['999999.' . str_repeat('a', 43)];
    }

    public function testLogoutRejectsMissingToken(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_LOGOUT, []);

        $this->assertProblem(422);
    }

    public function testLogoutRejectsNonStringToken(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->jsonRequest('POST', self::URI_LOGOUT, ['refresh_token' => ['a', 'b']]);

        $this->assertProblem(422);
    }

    /**
     * Фабрикация — не replay: такого токена мы никогда не выдавали, поэтому
     * в кладбище его хеша нет и отзывать нечего. Logout обязан ответить 204,
     * но живой ключ пользователя — не трогать.
     */
    public function testLogoutFabricatedTokenDoesNotKillSession(): void
    {
        $this->register();
        $body = $this->loginRequest();
        $userId = $body['user']['id'];

        $forged = $userId . '.' . str_repeat('a', 43);

        $this->client->jsonRequest('POST', self::URI_LOGOUT, ['refresh_token' => $forged]);

        self::assertResponseStatusCodeSame(204);

        $item = $this->refreshPool()->getItem('refresh.user.' . $userId);
        self::assertTrue($item->isHit(), 'фабрикованный токен унёс чужую сессию');
        self::assertArrayHasKey(hash('sha256', $body['refresh_token']), $item->get());
    }

    public function testRefreshFabricatedTokenDoesNotKillSession(): void
    {
        $this->register();
        $body = $this->loginRequest();
        $userId = $body['user']['id'];

        $forged = $userId . '.' . str_repeat('a', 43);

        $this->client->jsonRequest('POST', self::URI_REFRESH, ['refresh_token' => $forged]);
        $this->assertProblem(401);

        $item = $this->refreshPool()->getItem('refresh.user.' . $userId);
        self::assertTrue($item->isHit(), 'фабрикованный токен унёс чужую сессию');
        self::assertArrayHasKey(hash('sha256', $body['refresh_token']), $item->get());
    }
}
