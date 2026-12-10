<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use Dotclear\Helper\Validator\Exception\SchemaException;

/**
 * Vérifie les règles d'un schéma avant validation.
 *
 * Une règle inconnue (faute de frappe) ou une valeur de règle mal typée
 * lève une SchemaException au lieu d'être ignorée sans rien dire.
 */
final class RuleChecker
{
    public const FLAG       = 'flag';           // bool
    public const INT        = 'int';            // int
    public const UINT       = 'uint';           // int >= 0
    public const NUMBER     = 'number';         // int|float
    public const INT_PAIR   = 'int_pair';       // [int, int]
    public const NUMBER_PAIR = 'number_pair';   // [int|float, int|float]
    public const LIST       = 'list';           // array
    public const FILTERS    = 'filters';        // string|array<string|callable>
    public const REGEX      = 'regex';          // valid PCRE pattern
    public const IP         = 'ip';             // bool|'v4'|'v6'
    public const URL        = 'url';            // bool|list<non-empty-string> (allowed schemes)

    /**
     * @param array<string, mixed>                  $rules  The rules to check
     * @param array<string, self::*>                $spec   Rule name => expected kind
     * @param string                                $type   The validator type (for messages)
     *
     * @throws SchemaException
     */
    public static function check(array $rules, array $spec, string $type): void
    {
        foreach ($rules as $name => $value) {
            if (!isset($spec[$name])) {
                throw new SchemaException(sprintf(
                    'Unknown rule "%s" for type "%s" (known rules: %s)',
                    $name,
                    $type,
                    implode(', ', array_keys($spec))
                ));
            }

            if (!self::isValid($spec[$name], $value)) {
                throw new SchemaException(sprintf(
                    'Invalid value for rule "%s" of type "%s" (expected %s)',
                    $name,
                    $type,
                    $spec[$name]
                ));
            }
        }
    }

    private static function isValid(string $kind, mixed $value): bool
    {
        return match ($kind) {
            self::FLAG        => is_bool($value),
            self::INT         => is_int($value),
            self::UINT        => is_int($value) && $value >= 0,
            self::NUMBER      => is_int($value) || is_float($value),
            self::INT_PAIR    => is_array($value) && array_is_list($value) && count($value) === 2 && is_int($value[0]) && is_int($value[1]) && $value[0] <= $value[1],
            self::NUMBER_PAIR => is_array($value) && array_is_list($value) && count($value) === 2 && (is_int($value[0]) || is_float($value[0])) && (is_int($value[1]) || is_float($value[1])) && $value[0] <= $value[1],
            self::LIST        => is_array($value),
            self::FILTERS     => is_string($value) || is_array($value),
            self::REGEX       => is_string($value) && @preg_match($value, '') !== false,
            self::IP          => is_bool($value) || $value === 'v4' || $value === 'v6',
            self::URL         => is_bool($value) || (is_array($value) && $value !== [] && array_filter($value, static fn (mixed $scheme): bool => !is_string($scheme) || $scheme === '') === []),
            default           => false,
        };
    }
}
