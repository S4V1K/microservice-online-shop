<?php

namespace App\Console\Commands;

use Company\Consumer\Consumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:consume-stock')]
#[Description('Consumer stock query')]
class ConsumerCommand extends Command
{
    public function handle(): int
    {
        app(Consumer::class)->consume();

        return self::SUCCESS;
    }
}
