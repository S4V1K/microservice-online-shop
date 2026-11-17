<?php

namespace App\Exception;

use RuntimeException;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(401)]
class WrongCredentialsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("Wrong credentials");
    }
}
