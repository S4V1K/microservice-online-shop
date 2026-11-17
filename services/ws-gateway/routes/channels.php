<?php

use App\Broadcasting\Channels;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(Channels::ORDERS, function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel(Channels::RECEIPTS, function ($user, $id) {
    return (int) $user->id === (int) $id;
});
