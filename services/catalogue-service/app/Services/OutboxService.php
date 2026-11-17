<?php

namespace App\Services;

use App\Models\OutboxEvent;
use Illuminate\Support\Str;

class OutboxService
{
    public function record(string $routingKey, array $payload): OutboxEvent
    {
        return OutboxEvent::create([
            'event_id' => (string) Str::uuid(),
            'routing_key' => $routingKey,
            'payload' => $payload,
        ]);
    }
}
