<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use Dotclear\Helper\Validator\Exception\SchemaException;

/**
 * Checks the rules of a schema before validation.
 *
 * An unknown rule (typo) or a badly typed rule value
 * throws a SchemaException instead of being silently ignored.
 */
final class RuleChecker
{
    /**
     * @var string FLAG bool
     */
    public const FLAG = 'flag';

    /**
     * @var string INT int
     */
    public const INT = 'int';

    /**
     * @var string  UINT int >= 0
     */
    public const UINT = 'uint';

    /**
     * @var string NUMBER int|float
     */
    public const NUMBER = 'number';

    /**
     * @var string INT_PAIR [int, int]
     */
    public const INT_PAIR = 'int_pair';

    /**
     * @var string NUMBER_PAIR [int|float, int|float]
     */
    public const NUMBER_PAIR = 'number_pair';

    /**
     * @var string LIST array
     */
    public const LIST = 'list';

    /**
     * @var string FILTERS string|array<string|callable>
     */
    public const FILTERS = 'filters';

    /**
     * @var string REGEX valid PCRE pattern
     */
    public const REGEX = 'regex';

    /**
     * @var string IP true|'v4'|'v6'
     */
    public const IP = 'ip';

    /**
     * @var string URL bool|list<non-empty-string> (allowed schemes)
     */
    public const URL = 'url';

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
            self::INT_PAIR    => is_array($value) && array_is_list($value) && count($value) === 2 && is_int($value[0]) && is_int($value[1]) && $value[0]                                                   <= $value[1],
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
