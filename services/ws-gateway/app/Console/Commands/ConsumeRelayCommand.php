<?php

namespace App\Console\Commands;

use Company\Consumer\Consumer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:consume-relay')]
#[Description('Consume events for ws-relay')]
class ConsumeRelayCommand extends Command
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
