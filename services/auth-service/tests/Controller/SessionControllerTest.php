<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Сессия — это три ключа в Redis: refresh.user.{id} (живые хеши),
 * refresh.dead.user.{id} (кладбище) и refresh.grace.user.{id} (окно амнистии
 * 60 секунд). Refresh-токен передаётся только в httpOnly-cookie.
 *
 * Ротация убирает старый хеш из живого списка и пишет его сразу в кладбище
 * и в grace. Повтор старого токена в пределах grace-окна амнистируется
 * (снова ротируется), после окна — replay, удаляющий все сессии пользователя.
 */
final class SessionControllerTest extends ApiTestCase
{
    /* ---------------------------------------------------------------------
     |  POST /api/v1/auth/refresh
     | ------------------------------------------------------------------ */

    public function testRefreshReturnsAccessTokenAndRotatesCookie(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $oldToken = $login['refresh_token'];

        $this->client->request('POST', self::URI_REFRESH);

        self::assertResponseStatusCodeSame(200);

        $body = $this->json();
        self::assertSame(
            ['access_token', 'token_type', 'expires_in', 'user'],
            array_keys($body),
            'refresh_token не должен возвращаться в теле — только httpOnly-cookie'
        );
        self::assertArrayNotHasKey('refresh_token', $body);
        self::assertSame('Bearer', $body['token_type']);
        self::assertSame(3600, $body['expires_in']);
        self::assertSame($login['user']['id'], $body['user']['id']);

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie, 'refresh не выставил новую refresh-cookie');
        $newToken = (string) $cookie->getValue();

        self::assertNotSame($oldToken, $newToken, 'refresh не ротировался');
        self::assertMatchesRegularExpression('/^\d+\.[A-Za-z0-9_-]{43}$/', $newToken);
        $this->assertIssuedRefreshCookie($cookie, $newToken);

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', $headers->get('Cache-Control'));
        self::assertSame('no-cache', $headers->get('Pragma'));
    }

    public function testRefreshNewAccessTokenIsAcceptedByMe(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->request('POST', self::URI_REFRESH);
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
        $oldToken = $login['refresh_token'];

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $newToken = (string) $cookie->getValue();

        $item = $this->refreshPool()->getItem('refresh.user.'.$login['user']['id']);
        self::assertTrue($item->isHit());
        self::assertSame(
            [hash('sha256', $newToken)],
            array_keys($item->get()),
            'старый хеш должен уйти, новый прийти, счётчик — остаться одним ключом'
        );
        self::assertArrayNotHasKey(hash('sha256', $oldToken), $item->get());
        self::assertStringNotContainsString($newToken, serialize($item->get()));
    }

    public function testRefreshWritesRotatedTokenToGraceAndDead(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];
        $oldToken = $login['refresh_token'];
        $oldHash = hash('sha256', $oldToken);

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);

        $dead = $this->refreshPool()->getItem('refresh.dead.user.'.$userId);
        $grace = $this->refreshPool()->getItem('refresh.grace.user.'.$userId);

        self::assertTrue($dead->isHit(), 'погашенный токен не попал в кладбище');
        self::assertTrue($grace->isHit(), 'погашенный токен не попал в grace');
        self::assertArrayHasKey($oldHash, $dead->get());
        self::assertArrayHasKey($oldHash, $grace->get());
        self::assertSame($dead->get()[$oldHash], $grace->get()[$oldHash], 'время погашения в dead и grace должно совпадать');

        self::assertEqualsWithDelta(
            self::GRACE_TTL,
            $this->graceKeyTtl($userId, $oldToken),
            15,
            'TTL grace-ключа не 60 секунд'
        );
    }

    public function testRefreshIssueThirtyDayTtlOnRotation(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);

        $ttl = $this->sessionTtl($login['user']['id'], (string) $cookie->getValue());
        self::assertEqualsWithDelta(self::REFRESH_TTL, $ttl, 60, 'TTL после ротации не 30 дней');
    }

    public function testRefreshAmnestiesRotatedOldTokenWithinGrace(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];
        $oldToken = $login['refresh_token'];

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);
        $first = $this->responseRefreshCookie();
        self::assertNotNull($first);
        $tokenAfterFirstRefresh = (string) $first->getValue();

        // потерянный ответ: клиент остался со старым токеном и повторяет запрос в пределах grace
        $this->setRefreshCookie($oldToken);
        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200, 'погашенный токен в grace-окне должен амнистироваться');

        $second = $this->responseRefreshCookie();
        self::assertNotNull($second);
        $tokenAfterSecondRefresh = (string) $second->getValue();

        self::assertNotSame($oldToken, $tokenAfterSecondRefresh);
        self::assertNotSame($tokenAfterFirstRefresh, $tokenAfterSecondRefresh);

        $item = $this->refreshPool()->getItem('refresh.user.'.$userId);
        $live = $item->get();
        self::assertArrayHasKey(hash('sha256', $tokenAfterSecondRefresh), $live, 'амнистия должна выдать новый живой токен');
        self::assertArrayNotHasKey(hash('sha256', $oldToken), $live, 'старый токен должен уйти из живого списка');

        // повторная ротация снова записывает старый токен в grace — окно перезаведено
        $grace = $this->refreshPool()->getItem('refresh.grace.user.'.$userId);
        self::assertArrayHasKey(hash('sha256', $oldToken), $grace->get());
    }

    public function testRefreshReplayOfOldTokenAfterGraceExpiredKillsNewestSession(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];
        $t0 = $login['refresh_token'];

        // первый цикл: t0 -> t1
        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);
        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $t1 = (string) $cookie->getValue();

        // второй цикл: t1 -> t2, копия t0 у вора устарела
        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);
        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $t2 = (string) $cookie->getValue();

        // grace-окно истекло: ключ ещё есть, но timestamp старше graceTtl
        $graceItem = $this->refreshPool()->getItem('refresh.grace.user.'.$userId);
        self::assertTrue($graceItem->isHit());
        $stale = array_map(
            static fn (): int => time() - self::GRACE_TTL - 1,
            $graceItem->get(),
        );
        $graceItem->set($stale);
        $graceItem->expiresAfter(self::GRACE_TTL);
        $this->refreshPool()->save($graceItem);

        // вор предъявляет старую копию
        $this->setRefreshCookie($t0);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);

        // самый свежий токен жертвы теперь тоже мёртв
        $this->setRefreshCookie($t2);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);

        $pool = $this->refreshPool();
        foreach (['refresh.user.', 'refresh.dead.user.', 'refresh.grace.user.'] as $prefix) {
            self::assertFalse(
                $pool->getItem($prefix.$userId)->isHit(),
                'после replay ключ '.$prefix.$userId.' должен быть удалён целиком'
            );
        }
    }

    public function testRefreshReplayAfterGraceKeyDeletedKillsNewestSession(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];
        $oldToken = $login['refresh_token'];

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);
        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $newToken = (string) $cookie->getValue();

        $this->refreshPool()->deleteItem('refresh.grace.user.'.$userId);

        $this->setRefreshCookie($oldToken);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);

        $this->setRefreshCookie($newToken);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);

        self::assertFalse($this->refreshPool()->getItem('refresh.user.'.$userId)->isHit());
        self::assertFalse($this->refreshPool()->getItem('refresh.dead.user.'.$userId)->isHit());
    }

    #[DataProvider('provideMalformedRefreshTokens')]
    public function testRefreshRejectsMalformedToken(string $token): void
    {
        $this->register();
        $this->loginRequest();

        $this->setRefreshCookie($token);
        $this->client->request('POST', self::URI_REFRESH);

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

        $this->setRefreshCookie('999999.'.str_repeat('a', 43));
        $this->client->request('POST', self::URI_REFRESH);

        $this->assertProblem(401);
    }

    public function testRefreshRejectsTokenOfDeletedUserAndWipesSession(): void
    {
        $user = $this->register()['user'];
        $login = $this->loginRequest();
        $userId = $login['user']['id'];

        $em = $this->entityManager();
        $userEntity = $em->getRepository(User::class)->find($user['id']);
        $em->remove($userEntity);
        $em->flush();

        $this->client->request('POST', self::URI_REFRESH);

        $this->assertProblem(401);

        $pool = $this->refreshPool();
        self::assertFalse(
            $pool->getItem('refresh.user.'.$userId)->isHit(),
            'сессия удалённого пользователя должна быть вычищена из Redis'
        );
        self::assertFalse($pool->getItem('refresh.dead.user.'.$userId)->isHit());
        self::assertFalse($pool->getItem('refresh.grace.user.'.$userId)->isHit());
    }

    public function testRefreshIgnoresBearerAndBodyTokenWithoutCookie(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->clearRefreshCookie();

        // токен в теле и Authorization игнорируется: refresh читает только cookie
        $this->client->jsonRequest(
            'POST',
            self::URI_REFRESH,
            ['refresh_token' => $login['refresh_token']],
            server: $this->bearer($login['refresh_token']),
        );

        $this->assertProblem(401);
        self::assertTrue(
            $this->refreshPool()->getItem('refresh.user.'.$login['user']['id'])->isHit(),
            'запрос без cookie не должен трогать живые сессии'
        );
    }

    public function testRefreshRejectsMissingCookie(): void
    {
        $this->register();
        $login = $this->loginRequest();

        $this->clearRefreshCookie();

        $this->client->request('POST', self::URI_REFRESH);

        $this->assertProblem(401);
        self::assertTrue($this->refreshPool()->getItem('refresh.user.'.$login['user']['id'])->isHit());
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
        $userId = $login['user']['id'];
        $token = $login['refresh_token'];

        $this->client->request('POST', self::URI_LOGOUT);

        self::assertResponseStatusCodeSame(204);
        self::assertEmpty($this->client->getResponse()->getContent(), '204 не должен иметь тела');

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', $headers->get('Cache-Control'));
        self::assertSame('no-cache', $headers->get('Pragma'));

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie, 'logout должен прислать очищающую cookie');
        $this->assertClearedRefreshCookie($cookie);
        self::assertNull(
            $this->client->getCookieJar()->get(self::REFRESH_COOKIE, self::REFRESH_COOKIE_PATH, 'localhost'),
            'очищающая cookie должна удалиться из cookie-jar'
        );

        $pool = $this->refreshPool();
        self::assertFalse(
            $pool->getItem('refresh.user.'.$userId)->isHit(),
            'logout не удалил ключ сессии'
        );
        self::assertFalse($pool->getItem('refresh.dead.user.'.$userId)->isHit());
        self::assertFalse($pool->getItem('refresh.grace.user.'.$userId)->isHit());

        $this->setRefreshCookie($token);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);
    }

    public function testLogoutNeedsNoBearerHeader(): void
    {
        $this->register();
        $this->loginRequest();

        $this->client->request('POST', self::URI_LOGOUT);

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
        $userId = $first['user']['id'];

        // два логина — один ключ, два хеша
        $item = $this->refreshPool()->getItem('refresh.user.'.$userId);
        self::assertCount(2, $item->get(), 'два логина должны жить в одном ключе');

        $this->setRefreshCookie($first['refresh_token']);
        $this->client->request('POST', self::URI_LOGOUT);
        self::assertResponseStatusCodeSame(204);

        // logout вычищает ключ целиком, а не один хеш
        self::assertFalse($this->refreshPool()->getItem('refresh.user.'.$userId)->isHit());

        $this->setRefreshCookie($second['refresh_token']);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);
    }

    public function testLogoutWithRotatedTokenKillsSession(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];
        $oldToken = $login['refresh_token'];

        $this->client->request('POST', self::URI_REFRESH);
        self::assertResponseStatusCodeSame(200);
        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $newToken = (string) $cookie->getValue();

        // logout пришёл со старой cookie — например, ответ refresh потерялся
        $this->setRefreshCookie($oldToken);
        $this->client->request('POST', self::URI_LOGOUT);
        self::assertResponseStatusCodeSame(204);

        $pool = $this->refreshPool();
        self::assertFalse($pool->getItem('refresh.user.'.$userId)->isHit());
        self::assertFalse($pool->getItem('refresh.dead.user.'.$userId)->isHit());
        self::assertFalse($pool->getItem('refresh.grace.user.'.$userId)->isHit());

        $this->setRefreshCookie($newToken);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);
    }

    #[DataProvider('provideIdempotentLogoutTokens')]
    public function testLogoutIsIdempotentForGarbageToken(string $token): void
    {
        $this->register();
        $this->loginRequest();

        $this->setRefreshCookie($token);
        $this->client->request('POST', self::URI_LOGOUT);

        self::assertResponseStatusCodeSame(204);
        self::assertEmpty($this->client->getResponse()->getContent());

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie);
        $this->assertClearedRefreshCookie($cookie);
    }

    public static function provideIdempotentLogoutTokens(): iterable
    {
        yield 'мусор без точки' => ['totally-broken'];
        yield 'мусор с точкой' => ['12.34'];
        yield 'jwt' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.sig'];
        yield 'неизвестный, но корректный' => ['999999.'.str_repeat('a', 43)];
    }

    public function testLogoutWithoutCookieIsNoContentAndKeepsSession(): void
    {
        $this->register();
        $login = $this->loginRequest();
        $userId = $login['user']['id'];

        $this->clearRefreshCookie();

        $this->client->request('POST', self::URI_LOGOUT);

        self::assertResponseStatusCodeSame(204);
        self::assertEmpty($this->client->getResponse()->getContent());

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie, 'logout без cookie всё равно должен прислать очищающую cookie');
        $this->assertClearedRefreshCookie($cookie);

        self::assertTrue(
            $this->refreshPool()->getItem('refresh.user.'.$userId)->isHit(),
            'logout без токена не должен трогать живые сессии'
        );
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

        $forged = $userId.'.'.str_repeat('a', 43);

        $this->setRefreshCookie($forged);
        $this->client->request('POST', self::URI_LOGOUT);

        self::assertResponseStatusCodeSame(204);

        $item = $this->refreshPool()->getItem('refresh.user.'.$userId);
        self::assertTrue($item->isHit(), 'фабрикованный токен унёс чужую сессию');
        self::assertArrayHasKey(hash('sha256', $body['refresh_token']), $item->get());
    }

    public function testRefreshFabricatedTokenDoesNotKillSession(): void
    {
        $this->register();
        $body = $this->loginRequest();
        $userId = $body['user']['id'];

        $forged = $userId.'.'.str_repeat('a', 43);

        $this->setRefreshCookie($forged);
        $this->client->request('POST', self::URI_REFRESH);
        $this->assertProblem(401);

        $item = $this->refreshPool()->getItem('refresh.user.'.$userId);
        self::assertTrue($item->isHit(), 'фабрикованный токен унёс чужую сессию');
        self::assertArrayHasKey(hash('sha256', $body['refresh_token']), $item->get());
    }
}
