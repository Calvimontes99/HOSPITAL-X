<?php

namespace App\Domain\Admissions\Exceptions;

use RuntimeException;

class AdmissionConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
