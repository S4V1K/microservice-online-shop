<?php

namespace Company\Jwt\Exceptions;

use Exception;

class InvalidTokenException extends Exception
{
    public function __construct()
    {
        parent::__construct('Invalid or expired token');
    }
}
