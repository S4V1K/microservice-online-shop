<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;
use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthControllerTest extends ApiTestCase
{
    /* ---------------------------------------------------------------------
     |  POST /api/v1/auth/register
     | ------------------------------------------------------------------ */

    public function testRegisterReturnsCreatedUser(): void
    {
        $body = $this->register(name: 'Test User');

        self::assertSame(['user'], array_keys($body));
        self::assertSame(['id', 'name', 'email'], array_keys($body['user']));
        self::assertIsInt($body['user']['id']);
        self::assertSame('Test User', $body['user']['name']);
        self::assertSame(self::EMAIL, $body['user']['email']);
    }

    public function testRegisterNeverLeaksPassword(): void
    {
        $this->register();

        $content = $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('password', $content);
        self::assertStringNotContainsString('$2y$', $content, 'в ответе засветился bcrypt-хеш');
    }

    public function testRegisterLowercasesEmail(): void
    {
        $body = $this->register(email: 'MiXeD@Example.COM');

        self::assertSame('mixed@example.com', $body['user']['email']);
    }

    public function testRegisterIgnoresUnknownFields(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 'Test User',
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'role' => 'admin',
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('role', $this->json()['user']);
    }

    public function testRegisterRejectsDuplicateEmailIgnoringCase(): void
    {
        $this->register();
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 'Another User',
            'email' => 'TEST@EXAMPLE.COM',
            'password' => self::PASSWORD,
        ]);

        $this->assertProblem(422);
    }

    public function testRegisterRejectsBlankFields(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => '',
            'email' => '',
            'password' => '',
        ]);

        $this->assertProblem(422);

        $detail = $this->json()['detail'];
        self::assertStringContainsString('name', $detail);
        self::assertStringContainsString('email', $detail);
        self::assertStringContainsString('password', $detail);
    }

    public function testRegisterRejectsNonStringFields(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 123,
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

        // сообщение приходит от сериализатора, до валидатора: Assert\Type не срабатывает
        $this->assertProblem(422);
        self::assertSame('name: This value should be of type null|string.', $this->json()['detail']);
    }

    public function testRegisterRejectsWeakPassword(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 'Test User',
            'email' => self::EMAIL,
            'password' => 'password',
        ]);

        $this->assertProblem(422);
        self::assertStringContainsString('password strength', $this->json()['detail']);
    }

    public function testRegisterAcceptsPasswordOfExactly72Bytes(): void
    {
        $password = substr(str_repeat('aB3!xZ9', 11), 0, 72);
        self::assertSame(72, strlen($password));

        $this->register(password: $password);
    }

    public function testRegisterRejectsPasswordLongerThan72Bytes(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 'Test User',
            'email' => self::EMAIL,
            'password' => substr(str_repeat('aB3!xZ9', 11), 0, 73),
        ]);

        $this->assertProblem(422);
        self::assertStringContainsString('password', $this->json()['detail']);
    }

    public function testRegisterRejectsOverlongEmail(): void
    {
        $this->client->jsonRequest('POST', self::URI_REGISTER, [
            'name' => 'Test User',
            'email' => str_repeat('a', 250) . '@example.com',
            'password' => self::PASSWORD,
        ]);

        $this->assertProblem(422);
        self::assertStringContainsString('email', $this->json()['detail']);
    }

    public function testRegisterRejectsBrokenJson(): void
    {
        $this->client->request(
            'POST',
            self::URI_REGISTER,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"name": "Test"',
        );

        self::assertResponseStatusCodeSame(400);
    }

    public function testRegisterRejectsRequestWithoutContentType(): void
    {
        // Request::create() подставляет form-urlencoded всем POST без заголовка,
        // поэтому «нет Content-Type» моделируем пустым значением
        $this->client->request(
            'POST',
            self::URI_REGISTER,
            server: ['CONTENT_TYPE' => ''],
            content: '{"name":"Test"}',
        );

        self::assertResponseStatusCodeSame(415);
    }

    /* ---------------------------------------------------------------------
     |  POST /api/v1/auth/login
     | ------------------------------------------------------------------ */

    public function testLoginReturnsAccessTokenAndSetsRefreshCookie(): void
    {
        $this->register();

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);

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
        self::assertSame(self::EMAIL, $body['user']['email']);

        // access — подписанный JWT из трёх сегментов
        self::assertCount(3, explode('.', $body['access_token']), 'access_token не похож на JWT');

        $cookie = $this->responseRefreshCookie();
        self::assertNotNull($cookie, 'login не выставил refresh-cookie');
        $refreshToken = (string) $cookie->getValue();

        // refresh — непрозрачная пара {userId}.{random}: два сегмента, без точки в хвосте
        self::assertCount(2, explode('.', $refreshToken), 'refresh_token не похож на {id}.{random}');
        self::assertMatchesRegularExpression('/^\d+\.[A-Za-z0-9_-]{43}$/', $refreshToken);
        self::assertStringStartsWith((string) $body['user']['id'].'.', $refreshToken);
        self::assertNotSame($body['access_token'], $refreshToken);
        $this->assertIssuedRefreshCookie($cookie, $refreshToken);

        self::assertSame(
            $refreshToken,
            $this->client->getCookieJar()->get(self::REFRESH_COOKIE, self::REFRESH_COOKIE_PATH, 'localhost')?->getValue(),
            'refresh-cookie не попала в cookie-jar браузера'
        );

        $headers = $this->client->getResponse()->headers;
        self::assertStringContainsString('no-store', $headers->get('Cache-Control'));
        self::assertSame('no-cache', $headers->get('Pragma'));
    }

    public function testLoginStoresOnlyHashOfRefreshToken(): void
    {
        $this->register();
        $body = $this->loginRequest();

        $item = $this->refreshPool()->getItem('refresh.user.' . $body['user']['id']);
        self::assertTrue($item->isHit(), 'сессия в Redis не появилась');

        $list = $item->get();
        self::assertSame([hash('sha256', $body['refresh_token'])], array_keys($list), 'в Redis не только sha256');
        self::assertStringNotContainsString($body['refresh_token'], serialize($list), 'в Redis засветился сырой refresh_token');
    }

    public function testLoginIssueRefreshTtlOfThirtyDays(): void
    {
        $this->register();
        $body = $this->loginRequest();

        $ttl = $this->sessionTtl($body['user']['id'], $body['refresh_token']);
        self::assertEqualsWithDelta(2592000, $ttl, 60, 'TTL refresh-сессии не 30 дней');
    }

    public function testLoginAcceptsEmailInAnyCase(): void
    {
        $this->register(email: 'mixed@example.com');

        $token = $this->login(email: 'MIXED@Example.com');

        self::assertNotEmpty($token);
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $this->register();

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => self::EMAIL,
            'password' => 'Wr0ng!passw0rd',
        ]);

        $this->assertProblem(401);
    }

    public function testLoginHidesUnknownEmailBehindWrongCredentials(): void
    {
        $this->register();

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => self::EMAIL,
            'password' => 'Wr0ng!passw0rd',
        ]);
        $this->assertProblem(401);
        $wrongPassword = $this->json();

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => 'nobody@example.com',
            'password' => self::PASSWORD,
        ]);
        $this->assertProblem(401);

        self::assertSame(
            $wrongPassword,
            $this->json(),
            'неизвестный email отличился от неверного пароля — можно перебирать пользователей'
        );
    }

    public function testLoginAcceptsEmailLongerThan72Bytes(): void
    {
        $email = 'long.' . str_repeat('email', 15) . '@example.com';
        $this->register(email: $email);

        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => $email,
            'password' => self::PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(200);
    }

    /* ---------------------------------------------------------------------
     |  GET /api/v1/auth/me
     | ------------------------------------------------------------------ */

    public function testMeReturnsCurrentUser(): void
    {
        $user = $this->register()['user'];
        $token = $this->login();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($token));

        self::assertResponseStatusCodeSame(200);

        $body = $this->json();
        self::assertSame(['user'], array_keys($body));
        self::assertSame($user['id'], $body['user']['id']);
        self::assertSame(self::EMAIL, $body['user']['email']);
        self::assertStringContainsString('Authorization', $this->client->getResponse()->headers->get('Vary'));
    }

    public function testMeAcceptsLowercaseSchemeAndExtraSpaces(): void
    {
        $this->register();
        $token = $this->login();

        $this->client->request('GET', self::URI_ME, server: ['HTTP_AUTHORIZATION' => 'bearer   ' . $token]);

        self::assertResponseStatusCodeSame(200);
    }

    public function testMeWithoutAuthorizationHeaderReturnsJsonError(): void
    {
        $this->client->request('GET', self::URI_ME);

        self::assertFalse(
            $this->client->getRequest()->headers->has('Accept'),
            'тест бессмысленен: клиент отправил Accept'
        );
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        // ровно тот документ, который получит фронт в проде: ни class, ни trace
        $body = $this->json();
        self::assertSame(['type', 'title', 'status', 'detail'], array_keys($body));
        self::assertSame(401, $body['status']);
        self::assertNotSame('', $body['detail']);
    }

    #[DataProvider('provideMalformedAuthorizationHeaders')]
    public function testMeRejectsMalformedAuthorizationHeader(string $header): void
    {
        $this->client->request('GET', self::URI_ME, server: ['HTTP_AUTHORIZATION' => $header]);

        $this->assertProblem(401);
    }

    public static function provideMalformedAuthorizationHeaders(): iterable
    {
        yield 'чужая схема' => ['Basic abc'];
        yield 'bearer без токена' => ['Bearer'];
        yield 'bearer с одними пробелами' => ['Bearer    '];
        yield 'мусор' => ['not-a-token'];
        yield 'токен без схемы' => [str_repeat('a', 40)];
    }

    public function testMeRejectsExpiredToken(): void
    {
        $this->register();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($this->mintToken(['exp' => time() - 60])));

        $this->assertProblem(401);
    }

    public function testMeRejectsTokenFromAnotherIssuer(): void
    {
        $this->register();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($this->mintToken(['iss' => 'catalog-service'])));

        $this->assertProblem(401);
    }

    public function testMeRejectsTokenSignedWithAnotherSecret(): void
    {
        $this->register();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($this->mintToken(secret: str_repeat('f', 64))));

        $this->assertProblem(401);
    }

    public function testMeRejectsTokenOfDeletedUser(): void
    {
        $this->register();

        $this->client->request('GET', self::URI_ME, server: $this->bearer($this->mintToken(['sub' => '999'])));

        $this->assertProblem(401);
    }

    /* ---------------------------------------------------------------------
     |  helpers
     | ------------------------------------------------------------------ */

    private function login(string $email = self::EMAIL, string $password = self::PASSWORD): string
    {
        $this->client->jsonRequest('POST', self::URI_LOGIN, [
            'email' => $email,
            'password' => $password,
        ]);

        self::assertResponseStatusCodeSame(200, 'логин в фикстуре не удалась');

        return $this->json()['access_token'];
    }

    private function mintToken(array $claims = [], ?string $secret = null): string
    {
        $payload = $claims + [
            'iss' => 'auth-service',
            'sub' => '1',
            'iat' => time() - 10,
            'exp' => time() + 3600,
        ];

        $secret ??= $_SERVER['JWT_SECRET'] ?? $_ENV['JWT_SECRET'] ?? null;
        self::assertNotNull($secret, 'JWT_SECRET не задан');

        return JWT::encode($payload, $secret, 'HS256');
    }
}
