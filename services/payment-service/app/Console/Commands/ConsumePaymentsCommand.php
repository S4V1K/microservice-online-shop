<?php

namespace App\Console\Commands;

use Company\Consumer\Consumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:consume-payments')]
#[Description('Command description')]
class ConsumePaymentsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        app(Consumer::class)->consume();

        return self::SUCCESS;
    }
}
