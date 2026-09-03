<?php

declare(strict_types=1);

namespace DearMenu\Shared\Helpers;

/**
 * Input Sanitization helpers.
 */
final class Sanitize
{
    /**
     * Sanitize a string for safe HTML output.
     */
    public static function html(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Sanitize an email address.
     */
    public static function email(string $value): string
    {
        return filter_var(trim($value), FILTER_SANITIZE_EMAIL) ?: '';
    }

    /**
     * Sanitize an integer.
     */
    public static function int(mixed $value): int
    {
        return (int)filter_var($value, FILTER_SANITIZE_NUMBER_INT);
    }

    /**
     * Sanitize a float.
     */
    public static function float(mixed $value): float
    {
        return (float)filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    }

    /**
     * Sanitize a URL.
     */
    public static function url(string $value): string
    {
        return filter_var(trim($value), FILTER_SANITIZE_URL) ?: '';
    }

    /**
     * Strip all HTML tags.
     */
    public static function stripTags(string $value): string
    {
        return strip_tags($value);
    }

    /**
     * Trim and sanitize a generic text input.
     */
    public static function text(mixed $value): string
    {
        return trim(strip_tags((string)$value));
    }

    /**
     * Sanitize a phone number (keep only digits and +).
     */
    public static function phone(string $value): string
    {
        return preg_replace('/[^\d+]/', '', trim($value));
    }

    /**
     * Sanitize an entire array recursively.
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function array(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $cleanKey = self::text($key);
            if (is_array($value)) {
                $clean[$cleanKey] = self::array($value);
            } else {
                $clean[$cleanKey] = self::text($value);
            }
        }
        return $clean;
    }
}
