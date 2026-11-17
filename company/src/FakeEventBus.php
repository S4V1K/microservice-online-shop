<?php

namespace Company\EventBus;

class FakeEventBus implements EventBus
{
    public array $published = [];

    public function publish(Envelope $envelope): void
    {
        $this->published[] = $envelope;
    }
}
