<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Exception;

use Exception;

/**
 * Exception thrown when validation fails
 */
final class ValidationException extends Exception
{
    /**
     * @param array<string, string>     $errors     Errors (key => message)
     * @param int                       $code       Exception code
     * @param Exception                 $previous   Previous exception
     */
    public function __construct(private array $errors, int $code = 0, ?Exception $previous = null)
    {
        parent::__construct(
            sprintf(__('Validation failed: %s'), implode(', ', $this->errors)),
            $code,
            $previous
        );
    }

    /**
     * Gets all errors
     *
     * @return array<string, string> Errors (key => message)
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Gets the first error
     */
    public function getFirstError(): string
    {
        $firstKey = array_key_first($this->errors);

        return $firstKey !== null ? $this->errors[$firstKey] : '';
    }

    /**
     * Gets the error of a given field
     */
    public function getError(string $field): string
    {
        return $this->errors[$field] ?? '';
    }

    /**
     * Checks whether a field has an error
     */
    public function hasError(string $field): bool
    {
        return isset($this->errors[$field]);
    }
}
