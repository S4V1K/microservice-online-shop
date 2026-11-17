<?php

namespace App\Exception;

use RuntimeException;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(422)]
class EmailAlreadyRegisteredException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("This email is already registered");
    }
}
