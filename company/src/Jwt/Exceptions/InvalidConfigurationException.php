<?php

namespace Company\Jwt\Exceptions;

use RuntimeException;

class InvalidConfigurationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('JWT_SECRET is not configured');
    }
}
