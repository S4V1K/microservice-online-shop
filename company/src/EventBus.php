<?php

namespace Company\EventBus;

interface EventBus
{
    public function publish(Envelope $envelope): void;
}
