<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Broadcast;

trait RegistersSpyBroadcaster
{
    public function spyBroadcasts(): SpyBroadcaster
    {
        Broadcast::extend('spy', fn () => new SpyBroadcaster);

        config(['broadcasting.connections.spy' => ['driver' => 'spy']]);
        config(['broadcasting.default' => 'spy']);

        return Broadcast::connection('spy');
    }
}
