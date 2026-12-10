<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;

/**
 * Trait handling compatibility between ArrayObject and array
 */
trait ArrayObjectTrait
{
    /**
     * Checks whether the value is an ArrayObject
     */
    protected static function isArrayObject(mixed $value): bool
    {
        return $value instanceof ArrayObject;
    }

    /**
     * Gets a value from an ArrayObject or an array
     *
     * @param array<string, mixed>|ArrayObject<string, mixed> $data
     */
    protected static function getValue(array|ArrayObject $data, string|int $key, mixed $default = null): mixed
    {
        return $data[$key] ?? $default;
    }

    /**
     * Sets a value in an ArrayObject or an array
     *
     * @param array<string, mixed>|ArrayObject<string, mixed> $data
     */
    protected static function setValue(array|ArrayObject &$data, string|int $key, mixed $value): void
    {
        if ($data instanceof ArrayObject) {
            // strval() is used to avoid numeric-string converted by PHP in integer when applied to an array-key
            $data[strval($key)] = $value;

            return;
        }

        // strval() is used to avoid numeric-string converted by PHP in integer when applied to an array-key
        $data[strval($key)] = $value;
    }

    /**
     * Checks whether a key exists in an ArrayObject or an array
     *
     * @param array<string, mixed>|ArrayObject<string, mixed> $data
     */
    protected static function hasKey(array|ArrayObject $data, string|int $key): bool
    {
        if ($data instanceof ArrayObject) {
            return array_key_exists($key, $data->getArrayCopy());
        }

        return array_key_exists($key, $data);
    }
}
