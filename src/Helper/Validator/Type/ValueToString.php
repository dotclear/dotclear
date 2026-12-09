<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

/**
 * Helper pour convertir des valeurs en string pour les messages d'erreur
 * Utilisé pour éviter les erreurs PHPStan sur les casts
 */
final class ValueToString
{
    /**
     * Convertit une valeur en string pour les messages d'erreur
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
     * Convertit un tableau de valeurs en tableau de strings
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
