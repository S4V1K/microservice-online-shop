<?php

namespace Company\Consumer;

use Company\EventBus\Envelope;

interface MessageHandler
{
    public function handle(Envelope $envelope): void;
}
