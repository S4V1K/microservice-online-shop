<?php

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Exception\InvalidTokenException;
use App\DTO\RefreshedSession;
use App\Entity\User;

class SessionService
{
    private const int REFRESH_TTL = 2592000;

    public function __construct(
        #[Autowire(service: 'cache.auth_refresh')]
        private readonly CacheItemPoolInterface $cache,

        private readonly AuthService $auth,
    ) {}

    public function start(User $user): string
    {
        return $this->rotate($user->getId());
    }

    public function refresh(string $token): RefreshedSession
    {
        $userId = $this->parseUserId($token);
        $hash = $this->hash($token);

        $item = $this->cache->getItem($this->key($userId));
        $list = $item->isHit() ? $item->get() : [];

        if (isset($list[$hash])) {
            try {
                $user = $this->auth->userById($userId);
            } catch (InvalidTokenException) {
                $this->cache->deleteItem($this->key($userId));
                throw new InvalidTokenException();
            }

            return new RefreshedSession($user, $this->rotate($userId, $token));
        }

        if ($this->isBuryed($userId, $hash)) {
            $this->cache->deleteItem($this->key($userId));
            throw new InvalidTokenException();
        }

        throw new InvalidTokenException();
    }

    public function logout(string $token): void
    {
        try {
            $userId = $this->parseUserId($token);
        } catch (InvalidTokenException) {
            return;
        }

        $hash = $this->hash($token);
        $live = $this->cache->getItem($this->key($userId));

        if ($live->isHit() && isset($live->get()[$hash])) {
            $this->cache->deleteItem($this->key($userId));
            $this->cache->deleteItem($this->keyDead($userId));

            return;
        }

        if ($this->isBuryed($userId, $hash)) {
            $this->cache->deleteItem($this->key($userId));
            $this->cache->deleteItem($this->keyDead($userId));
        }
    }

    private function rotate(int $userId, ?string $revokeHash = null): string
    {
        if (null !== $revokeHash) {
            $this->bury($userId, $this->hash($revokeHash));
        }

        $key = $this->key($userId);
        $item = $this->cache->getItem($key);
        $list = $item->isHit() ? $item->get() : [];

        if (null !== $revokeHash) {
            unset($list[$this->hash($revokeHash)]);
        }

        $token = $this->issue($userId);
        $list[$this->hash($token)] = time();

        $item->set($list);
        $item->expiresAfter(self::REFRESH_TTL);
        $this->cache->save($item);

        return $token;
    }

    private function bury(int $userId, string $hash)
    {
        $item = $this->cache->getItem($this->keyDead($userId));
        $list = $item->isHit() ? $item->get() : [];

        $cutoff = time() - self::REFRESH_TTL;
        $list = array_filter($list, static fn(int $ts): bool => $ts > $cutoff);

        $list[$hash] = time();

        $item->set($list);
        $item->expiresAfter(self::REFRESH_TTL);
        $this->cache->save($item);
    }

    private function key(int $userId): string
    {
        return 'refresh.user.' . $userId;
    }

    private function keyDead(int $userId): string
    {
        return 'refresh.dead.user.' . $userId;
    }

    private function isBuryed(int $userId, string $hash): bool
    {
        $item = $this->cache->getItem($this->keyDead($userId));

        return $item->isHit() && isset($item->get()[$hash]);
    }

    private function parseUserId(string $token): int
    {
        $parts = explode('.', $token);
        if (2 !== \count($parts) || '' === $parts[1] || !ctype_digit($parts[0])) {
            throw new InvalidTokenException();
        }

        return (int) $parts[0];
    }

    private function issue(int $userId): string
    {
        return $userId . '.' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
