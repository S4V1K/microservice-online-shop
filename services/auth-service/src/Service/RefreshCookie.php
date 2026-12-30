<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

class RefreshCookie
{
    public function __construct(
        #[Autowire('%app.cookie.name%')]
        private readonly string $name,
        #[Autowire('%app.cookie.path%')]
        private readonly string $path,
        #[Autowire('%app.cookie.secure%')]
        private readonly bool $secure,
        #[Autowire('%app.cookie.ttl%')]
        private readonly int $ttl,
    ) {}

    public function issue(string $token): Cookie
    {
        return Cookie::create(
            $this->name,
            $token,
            time() + $this->ttl,
            $this->path,
            null,
            $this->secure,
            true,
            false,
            Cookie::SAMESITE_LAX,
        );
    }

    public function clear(): Cookie
    {
        return Cookie::create(
            $this->name,
            null,
            1,
            $this->path,
            null,
            $this->secure,
            true,
            false,
            Cookie::SAMESITE_LAX,
        );
    }

    public function read(Request $request): string
    {
        $cookie = $request->cookies?->get($this->name);
        if (!is_string($cookie)) {
            return '';
        }

        return $cookie;
    }
}
