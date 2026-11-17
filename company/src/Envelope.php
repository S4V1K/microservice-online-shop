<?php

namespace Company\EventBus;

use Illuminate\Support\Str;

class Envelope
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public readonly string $eventId,
        public readonly string $eventType,
        public readonly string $source,
        public readonly string $timestamp,
        public readonly array $data
    ) {}

    public static function make(string $eventType, array $data): self
    {
        return new self(
            eventId: (string) Str::uuid(),
            eventType: (string) $eventType,
            source: config('app.name'),
            timestamp: now()->toIso8601String(),
            data: $data,
        );
    }

    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_type' => $this->eventType,
            'source' => $this->source,
            'timestamp' => $this->timestamp,
            'data' => $this->data,
        ];
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return new self(
            eventId: $data['event_id'],
            eventType: $data['event_type'],
            source: $data['source'],
            timestamp: $data['timestamp'],
            data: $data['data'],
        );
    }
}
