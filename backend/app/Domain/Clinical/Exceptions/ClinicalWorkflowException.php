<?php

namespace App\Domain\Clinical\Exceptions;

use RuntimeException;

class ClinicalWorkflowException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
