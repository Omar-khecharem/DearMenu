<?php

declare(strict_types=1);

namespace DearMenu\Shared\Exceptions;

/**
 * Validation exception (422 Unprocessable Entity).
 */
class ValidationException extends AppException
{
    /** @var array<string, string[]> */
    private array $errors;

    /**
     * @param array<string, string[]> $errors  Field => [messages]
     */
    public function __construct(array $errors, ?\Throwable $previous = null)
    {
        parent::__construct('Validation failed', 422, $previous);
        $this->errors = $errors;
    }

    /**
     * @return array<string, string[]>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get first error message for a field.
     */
    public function firstError(string $field): ?string
    {
        return $this->errors[$field][0] ?? null;
    }
}
