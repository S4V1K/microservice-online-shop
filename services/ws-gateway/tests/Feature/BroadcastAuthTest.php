<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BroadcastAuthTest extends TestCase
{
    private function token(int $userId, array $overrides = []): string
    {
        return JWT::encode(array_merge([
            'iss' => 'auth-service',
            'sub' => (string) $userId,
            'exp' => time() + 300,
        ], $overrides), config('auth-jwt.secret'), 'HS256');
    }

    private function authRequest(string $channel, ?string $token)
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->postJson('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => $channel,
        ], $headers);
    }

    public function test_authorizes_own_orders_channel(): void
    {
        $response = $this->authRequest('private-user.7.orders', $this->token(7));

        $response->assertOk()->assertJsonStructure(['auth']);
        $this->assertStringStartsWith(
            config('broadcasting.connections.reverb.key').':',
            $response->json('auth')
        );
    }

    public function test_authorizes_own_receipts_channel(): void
    {
        $this->authRequest('private-user.7.receipts', $this->token(7))
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_denies_foreign_channel(): void
    {
        $this->authRequest('private-user.8.orders', $this->token(7))->assertForbidden();
    }

    public function test_denies_without_token(): void
    {
        $this->authRequest('private-user.7.orders', null)->assertForbidden();
    }

    public function test_denies_malformed_token(): void
    {
        $response = $this->postJson('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-user.7.orders',
        ], ['Authorization' => 'Bearer not-a-jwt']);

        $response->assertForbidden();
    }

    public function test_denies_token_signed_with_wrong_secret(): void
    {
        $token = JWT::encode([
            'iss' => 'auth-service',
            'sub' => '7',
            'exp' => time() + 300,
        ], str_repeat('x', 32), 'HS256');

        $this->authRequest('private-user.7.orders', $token)->assertForbidden();
    }

    public static function invalidClaims(): array
    {
        return [
            'missing iss' => [['sub' => '7', 'exp' => time() + 300]],
            'wrong iss' => [['iss' => 'other-service', 'sub' => '7', 'exp' => time() + 300]],
            'missing sub' => [['iss' => 'auth-service', 'exp' => time() + 300]],
            'integer sub' => [['iss' => 'auth-service', 'sub' => 7, 'exp' => time() + 300]],
            'non-numeric sub' => [['iss' => 'auth-service', 'sub' => 'abc', 'exp' => time() + 300]],
            'numeric-ish sub' => [['iss' => 'auth-service', 'sub' => '7abc', 'exp' => time() + 300]],
            'zero sub' => [['iss' => 'auth-service', 'sub' => '0', 'exp' => time() + 300]],
            'expired' => [['iss' => 'auth-service', 'sub' => '7', 'exp' => time() - 60]],
        ];
    }

    #[DataProvider('invalidClaims')]
    public function test_denies_invalid_claims(array $claims): void
    {
        $token = JWT::encode($claims, config('auth-jwt.secret'), 'HS256');

        $this->authRequest('private-user.7.orders', $token)->assertForbidden();
    }

    public function test_denies_unknown_channel(): void
    {
        $this->authRequest('private-user.7.other', $this->token(7))->assertForbidden();
    }

    public function test_denies_empty_channel_name(): void
    {
        $this->authRequest('', $this->token(7))->assertForbidden();
    }
}
