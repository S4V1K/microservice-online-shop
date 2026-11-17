<?php

namespace Tests\Unit;

use App\Broadcasting\Channels;
use PHPUnit\Framework\TestCase;

class ChannelTest extends TestCase
{
    public function test_example(): void
    {
        $orderString = Channels::orders(7);

        $this->assertSame('user.7.orders', $orderString);

        $receiptString = Channels::receipts(7);

        $this->assertSame('user.7.receipts', $receiptString);
        $this->assertNotSame($orderString, $receiptString);
    }
}
