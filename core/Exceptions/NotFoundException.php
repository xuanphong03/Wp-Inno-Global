<?php

namespace App\Core\Exceptions;

class NotFoundException extends ApiException
{
    public function __construct(string $message = 'Resource not found', Exception $previous = null)
    {
        parent::__construct($message, 404, null, $previous);
    }
}

