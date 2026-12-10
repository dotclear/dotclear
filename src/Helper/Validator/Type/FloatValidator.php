<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Float validator
 */
final class FloatValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'in' => RuleChecker::LIST, 'not_in' => RuleChecker::LIST, 'min' => RuleChecker::NUMBER, 'max' => RuleChecker::NUMBER, 'range' => RuleChecker::NUMBER_PAIR];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'float');

        if ($value === null || $value === '') {
            return $default;
        }

        // A decimal comma (French and many other locales) is accepted: '1,5' is read as 1.5.
        // Only one comma and no dot, so '1,234.5' (thousands separator) is still refused.
        if (is_string($value) && preg_match('/^\s*[+-]?\d*,\d+\s*$/', $value) === 1) {
            $value = str_replace(',', '.', $value);
        }

        if (is_float($value)) {
            $floatValue = $value;
            if (!is_finite($floatValue)) {
                throw new InvalidArgumentException(__('Expected finite float value'));
            }
        } elseif (is_numeric($value)) {
            $floatValue = (float) $value;
            if (!is_finite($floatValue)) {
                throw new InvalidArgumentException(__('Expected finite float value'));
            }
        } else {
            throw new InvalidArgumentException(__('Expected float value'));
        }

        // Applies the validation rules
        $floatValue = $this->applyRules($floatValue, $rules);

        // Applies the output filters
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($floatValue, $filters);
        if (!is_float($result)) {
            throw new InvalidArgumentException(__('Expected float value after filtering'));
        }

        $floatValue = $result;
        if (!is_finite($floatValue)) {
            throw new InvalidArgumentException(__('Expected finite float value'));
        }

        return $floatValue;
    }

    /**
     * Applies the validation rules
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(float $value, array $rules): float
    {
        // Rule filter: applies filters first
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_float($result)) {
                throw new InvalidArgumentException(__('Expected float value after filtering'));
            }

            $value = $result;
            if (!is_finite($value)) {
                throw new InvalidArgumentException(__('Expected finite float value'));
            }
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
        if (isset($rules['min']) && is_numeric($rules['min']) && $value < $rules['min']) {
            throw new InvalidArgumentException(
                sprintf(__('Value must be >= %f'), $rules['min'])
            );
        }

        // Rule max: value must be lower than or equal to the given maximum
        if (isset($rules['max']) && is_numeric($rules['max']) && $value > $rules['max']) {
            throw new InvalidArgumentException(
                sprintf(__('Value must be <= %f'), $rules['max'])
            );
        }

        // Rule range: value must be between the two given values (inclusive)
        if (isset($rules['range']) && is_array($rules['range']) && count($rules['range']) === 2) {
            [$min, $max] = $rules['range'];
            if (is_numeric($min) && is_numeric($max) && ($value < $min || $value > $max)) {
                throw new InvalidArgumentException(
                    sprintf(__('Value must be between %f and %f'), $min, $max)
                );
            }
        }

        return $value;
    }
}
