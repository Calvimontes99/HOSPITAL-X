<?php

namespace App\Domain\PatientRegistry\Exceptions;

use RuntimeException;

class PatientIdentityConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
