<?php

namespace App\Console\Commands;

use Company\Consumer\Consumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:consume-saga')]
#[Description('Consume saga events from queue')]
class ConsumeSagaCommand extends Command
{
    public function handle()
    {
        app(Consumer::class)->consume();

        return self::SUCCESS;
    }
}
