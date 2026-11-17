<?php

namespace App\DTO;

use App\Entity\User;

class RefreshedSession
{
    public function __construct(
        public User $user,
        public string $token,
    ) {}
}
