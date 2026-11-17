<?php

namespace App\Console\Commands;

use Company\Consumer\Consumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:consume-billing')]
#[Description('Слушает события саги и создаёт чеки')]
class ConsumeBillingCommand extends Command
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
