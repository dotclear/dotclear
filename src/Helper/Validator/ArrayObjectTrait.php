<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;

/**
 * Trait pour gérer la compatibilité entre ArrayObject et array
 */
trait ArrayObjectTrait
{
    /**
     * Convertit ArrayObject ou array en array
     *
     * @param array<string, mixed>|ArrayObject<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected static function toArray(array|ArrayObject $data): array
    {
        return $data instanceof ArrayObject ? $data->getArrayCopy() : $data;
    }

    /**
     * Convertit array en ArrayObject
     *
     * @param array<string, mixed> $data
     *
     * @return ArrayObject<string, mixed>
     */
    protected static function toArrayObject(array $data): ArrayObject
    {
        return new ArrayObject($data);
    }

    /**
     * Vérifie si la valeur est un ArrayObject
     */
    protected static function isArrayObject(mixed $value): bool
    {
        return $value instanceof ArrayObject;
    }

    /**
     * Accède à une valeur dans ArrayObject ou array
     *
     * @param array<string, mixed>|ArrayObject<string, mixed> $data
     */
    protected static function getValue(array|ArrayObject $data, string|int $key, mixed $default = null): mixed
    {
        return $data[$key] ?? $default;
    }

    /**
     * Définit une valeur dans ArrayObject ou array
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
     * Vérifie si une clé existe dans ArrayObject ou array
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
