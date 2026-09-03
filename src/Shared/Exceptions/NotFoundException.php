<?php

declare(strict_types=1);

namespace DearMenu\Shared\Exceptions;

/**
 * 404 Not Found exception.
 */
class NotFoundException extends AppException
{
    public function __construct(string $message = 'Resource not found', ?\Throwable $previous = null)
    {
        parent::__construct($message, 404, $previous);
    }
}
