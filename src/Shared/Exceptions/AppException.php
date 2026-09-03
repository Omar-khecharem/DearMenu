<?php

declare(strict_types=1);

namespace DearMenu\Shared\Exceptions;

/**
 * Base application exception.
 */
class AppException extends \RuntimeException
{
    protected int $statusCode;

    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->statusCode = $code ?: 500;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
