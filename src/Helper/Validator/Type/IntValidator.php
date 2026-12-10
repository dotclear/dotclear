<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Integer validator
 */
final class IntValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'in' => RuleChecker::LIST, 'not_in' => RuleChecker::LIST, 'min' => RuleChecker::INT, 'max' => RuleChecker::INT, 'range' => RuleChecker::INT_PAIR];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'int');

        if ($value === null || $value === '') {
            return $default;
        }

        if (is_int($value)) {
            $intValue = $value;
        } elseif (is_string($value)) {
            $integer = trim($value);
            if ($integer === '') {
                return $default;
            }

            if (preg_match('/\A([+-]?)([0-9]+)\z/', $integer, $matches) !== 1) {
                throw new InvalidArgumentException(__('Expected integer value'));
            }

            $digits     = ltrim($matches[2], '0');
            $digits     = $digits === '' ? '0' : $digits;
            $normalized = ($matches[1] === '-' ? '-' : '') . $digits;

            $validated = filter_var($normalized, FILTER_VALIDATE_INT);
            if ($validated === false) {
                throw new InvalidArgumentException(__('Expected integer value'));
            }

            $intValue = $validated;
        } else {
            throw new InvalidArgumentException(__('Expected integer value'));
        }

        // Applies the validation rules
        $intValue = $this->applyRules($intValue, $rules);

        // Applies the output filters
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($intValue, $filters);
        if (!is_int($result)) {
            throw new InvalidArgumentException(__('Expected integer value after filtering'));
        }

        return $result;
    }

    /**
     * Applies the validation rules
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(int $value, array $rules): int
    {
        // Rule filter: applies filters first
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_int($result)) {
                throw new InvalidArgumentException(__('Expected integer value after filtering'));
            }

            $value = $result;
        }

        // Rule in: value must be in a list
        if (isset($rules['in']) && is_array($rules['in'])) {
            $inList = $rules['in'];
            if (!in_array($value, $inList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        __('Value must be one of: %s'),
                        implode(', ', ValueToString::convertArray($inList))
                    )
                );
            }
        }

        // Rule not_in: value must NOT be in a list
        if (isset($rules['not_in']) && is_array($rules['not_in'])) {
            $notInList = $rules['not_in'];
            if (in_array($value, $notInList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        __('Value must not be one of: %s'),
                        implode(', ', ValueToString::convertArray($notInList))
                    )
                );
            }
        }

        // Rule min: value must be greater than or equal to the given minimum
        if (isset($rules['min']) && is_int($rules['min']) && $value < $rules['min']) {
            throw new InvalidArgumentException(
                sprintf(__('Value must be >= %d'), $rules['min'])
            );
        }

        // Rule max: value must be lower than or equal to the given maximum
        if (isset($rules['max']) && is_int($rules['max']) && $value > $rules['max']) {
            throw new InvalidArgumentException(
                sprintf(__('Value must be <= %d'), $rules['max'])
            );
        }

        // Rule range: value must be between the two given values (inclusive)
        if (isset($rules['range']) && is_array($rules['range']) && count($rules['range']) === 2) {
            [$min, $max] = $rules['range'];
            if (is_int($min) && is_int($max) && ($value < $min || $value > $max)) {
                throw new InvalidArgumentException(
                    sprintf(__('Value must be between %d and %d'), $min, $max)
                );
            }
        }

        return $value;
    }
}
