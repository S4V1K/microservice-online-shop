<?php

namespace App\Exceptions;

use Exception;

class HasChildrenException extends Exception
{
    public function __construct()
    {
        return parent::__construct('This category has products or children');
    }

    public function render()
    {
        return response()->json(['message' => $this->message], 409);
    }
}
