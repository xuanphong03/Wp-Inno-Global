<?php

namespace App\Core\Exceptions;

class ValidationException extends ApiException
{
    public function __construct(string $message = 'Validation failed', $errors = null, Exception $previous = null)
    {
        parent::__construct($message, 422, $errors, $previous);
    }
}

