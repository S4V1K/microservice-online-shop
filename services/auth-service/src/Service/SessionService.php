<?php

namespace App\Service;

use App\DTO\RefreshedSession;
use App\Entity\User;
use App\Exception\InvalidTokenException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class SessionService
{
    public function __construct(
        #[Autowire(service: 'cache.auth_refresh')]
        private readonly CacheItemPoolInterface $cache,

        private readonly AuthService $auth,
        #[Autowire('%app.cookie.ttl%')]
        private int $refreshTtl,

        #[Autowire('%app.cookie.grace_ttl%')]
        private int $graceTtl,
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

        if (isset($list[$hash]) || $this->inGrace($userId, $hash)) {
            try {
                $user = $this->auth->userById($userId);
            } catch (InvalidTokenException) {
                $this->kill($userId);
                throw new InvalidTokenException;
            }

            return new RefreshedSession($user, $this->rotate($userId, $token));
        }

        if ($this->isBuryed($userId, $hash)) {
            $this->kill($userId);
            throw new InvalidTokenException;
        }

        throw new InvalidTokenException;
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
            $this->kill($userId);

            return;
        }

        if ($this->inGrace($userId, $hash)) {
            $this->kill($userId);

            return;
        }

        if ($this->isBuryed($userId, $hash)) {
            $this->kill($userId);
        }
    }

    private function rotate(int $userId, ?string $revokeHash = null): string
    {
        if ($revokeHash !== null) {
            $this->bury($userId, $this->hash($revokeHash));
        }

        $key = $this->key($userId);
        $item = $this->cache->getItem($key);
        $list = $item->isHit() ? $item->get() : [];

        if ($revokeHash !== null) {
            unset($list[$this->hash($revokeHash)]);
        }

        $token = $this->issue($userId);
        $list[$this->hash($token)] = time();

        $item->set($list);
        $item->expiresAfter($this->refreshTtl);
        $this->cache->save($item);

        return $token;
    }

    private function bury(int $userId, string $hash): void
    {
        $now = time();

        $deadKey = $this->cache->getItem($this->keyDead($userId));
        $graceKey = $this->cache->getItem($this->keyGrace($userId));

        $deadList = $deadKey->isHit() ? $deadKey->get() : [];
        $graceList = $graceKey->isHit() ? $graceKey->get() : [];

        $cutoff = $now - $this->refreshTtl;
        $graceCutoff = $now - $this->graceTtl;

        $deadList = array_filter($deadList, static fn (int $ts): bool => $ts > $cutoff);
        $graceList = array_filter($graceList, static fn (int $ts): bool => $ts > $graceCutoff);

        $deadList[$hash] = $now;
        $graceList[$hash] = $now;

        $deadKey->set($deadList);
        $graceKey->set($graceList);
        $deadKey->expiresAfter($this->refreshTtl);
        $graceKey->expiresAfter($this->graceTtl);

        $this->cache->save($deadKey);
        $this->cache->save($graceKey);
    }

    private function key(int $userId): string
    {
        return 'refresh.user.'.$userId;
    }

    private function keyDead(int $userId): string
    {
        return 'refresh.dead.user.'.$userId;
    }

    private function isBuryed(int $userId, string $hash): bool
    {
        $item = $this->cache->getItem($this->keyDead($userId));

        return $item->isHit() && isset($item->get()[$hash]);
    }

    private function parseUserId(string $token): int
    {
        $parts = explode('.', $token);
        if (\count($parts) !== 2 || $parts[1] === '' || ! ctype_digit($parts[0])) {
            throw new InvalidTokenException;
        }

        return (int) $parts[0];
    }

    private function issue(int $userId): string
    {
        return $userId.'.'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function keyGrace(int $userId): string
    {
        return 'refresh.grace.user.'.$userId;
    }

    private function kill(int $userId): void
    {
        $this->cache->deleteItems([
            $this->key($userId),
            $this->keyDead($userId),
            $this->keyGrace($userId),
        ]);
    }

    private function inGrace(int $userId, string $hash): bool
    {
        $item = $this->cache->getItem($this->keyGrace($userId));
        if (! $item->isHit()) {
            return false;
        }

        $list = $item->get();

        if (! isset($list[$hash])) {
            return false;
        }

        if (! ($list[$hash] > time() - $this->graceTtl)) {
            return false;
        }

        return true;
    }
}
