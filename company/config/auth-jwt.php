<?php

return [
    'secret' => env('JWT_SECRET'),
    'issuer' => 'auth-service',
    'leeway' => env('JWT_LEEWAY', 30),
];
