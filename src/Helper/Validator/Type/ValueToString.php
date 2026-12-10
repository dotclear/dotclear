<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

/**
 * Helper converting values to strings for error messages
 * Used to avoid PHPStan errors on casts
 */
final class ValueToString
{
    /**
     * Converts a value to a string for error messages
     */
    public static function convert(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return (string) $value;
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_array($value)) {
            return 'array';
        }
        if ($value instanceof \Stringable) {
            return $value->__toString();
        }

        return gettype($value);
    }

    /**
     * Converts an array of values to an array of strings
     *
     * @param array<int|string, mixed> $values
     *
     * @return list<string>
     */
    public static function convertArray(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            $result[] = self::convert($value);
        }

        return $result;
    }
}
