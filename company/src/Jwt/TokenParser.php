<?php

namespace Company\Jwt;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;
use Company\Jwt\Exceptions\InvalidTokenException;
use InvalidArgumentException;

class TokenParser
{
    public function __construct(
        private string $secret,
        private string $issuer,
        private int $leeway,
    ) {}

    public function userId(string $token): int
    {
        JWT::$leeway = $this->leeway;

        try {
            $claims = JWT::decode($token, new Key($this->secret, 'HS256'));
        } catch (UnexpectedValueException | InvalidArgumentException) {
            throw new InvalidTokenException();
        }

        if (!isset($claims->iss) || $claims->iss !== $this->issuer || !isset($claims->exp)) {
            throw new InvalidTokenException();
        }

        if (!isset($claims->sub) || !is_string($claims->sub) || !ctype_digit($claims->sub) || (int)$claims->sub === 0) {
            throw new InvalidTokenException();
        }

        return (int) $claims->sub;
    }
}
