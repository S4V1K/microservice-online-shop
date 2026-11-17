<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

#[Signature('events:consume-dlq')]
#[Description('Consume messages from the dead-letter queue')]
class ConsumeDlqCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $channel = app(AMQPStreamConnection::class)->channel();

        $channel->basic_consume(
            config('event-bus.dlq_queue'),
            '',
            false,     // no_local
            false,     // no_ack = false → ack вручную
            false,     // exclusive
            false,     // no_wait
            function (AMQPMessage $message) {
                Log::warning('Message from DLQ', ['body' => $message->getBody()]);
                $message->ack();
            },
        );

        while ($channel->is_open()) {
            $channel->wait();
        }

        return self::SUCCESS;
    }
}
