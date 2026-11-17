<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;
use App\Exception\InvalidTokenException;
use InvalidArgumentException;

class TokenManager
{
    public const int TTL = 3600;

    public function __construct(
        #[Autowire('%env(JWT_SECRET)%')]
        private readonly string $secret,
    ) {}

    public function issue(User $user): string
    {
        $payload = [
            'iss' => 'auth-service',
            'sub' => (string) $user->getId(),
            'iat' => time(),
            'exp' => time() + self::TTL,
            'jti' => bin2hex(random_bytes(16)),
        ];

        return JWT::encode($payload, $this->secret, 'HS256');
    }

    public function parse(string $token): int
    {
        $claims = null;

        try {
            $claims = JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (UnexpectedValueException | InvalidArgumentException) {
            throw new InvalidTokenException();
        }

        if (!isset($claims->iss) || $claims->iss !== 'auth-service') {
            throw new InvalidTokenException();
        }

        if (!isset($claims->sub) || !is_string($claims->sub) || !ctype_digit($claims->sub)) {
            throw new InvalidTokenException();
        }

        return (int) $claims->sub;
    }
}
