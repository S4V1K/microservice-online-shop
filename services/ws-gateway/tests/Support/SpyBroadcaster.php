<?php

namespace Tests\Support;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Support\Arr;

class SpyBroadcaster extends Broadcaster
{
    public array $calls = [];

    public function broadcast(array $channels, $event, array $payload = [])
    {
        Arr::pull($payload, 'socket');

        $this->calls[] = [
            'channels' => $this->formatChannels($channels),
            'event' => $event,
            'payload' => $payload,
        ];
    }

    public function auth($request)
    {
        return null;
    }

    public function validAuthenticationResponse($request, $result)
    {
        return null;
    }

    public function lastCall(): ?array
    {
        return $this->calls === [] ? null : $this->calls[array_key_last($this->calls)];
    }

    public function reset(): void
    {
        $this->calls = [];
    }
}
