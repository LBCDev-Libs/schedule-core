<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Exceptions;

use DomainException;

final class InvalidScheduleException extends DomainException
{
    /** @param  array<string, mixed>  $context */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
