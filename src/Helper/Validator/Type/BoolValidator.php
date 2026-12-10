<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Boolean validator
 */
final class BoolValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'true_only' => RuleChecker::FLAG, 'false_only' => RuleChecker::FLAG];

    /**
     * Values considered as true
     *
     * @var array<mixed>
     */
    private array $true_values = ['1', 'true', 'yes', 'on', 'y'];

    /**
     * Values considered as false
     *
     * @var array<mixed>
     */
    private array $false_values = ['0', 'false', 'no', 'off', 'n'];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'bool');

        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            $boolValue = $value;
        } elseif (is_string($value)) {
            $lower = strtolower($value);
            if (in_array($lower, $this->true_values, true)) {
                $boolValue = true;
            } elseif (in_array($lower, $this->false_values, true)) {
                $boolValue = false;
            } else {
                throw new InvalidArgumentException(__('Invalid boolean string value'));
            }
        } elseif (is_int($value)) {
            $boolValue = (bool) $value;
        } else {
            throw new InvalidArgumentException(__('Expected boolean value'));
        }

        // Applies the validation rules
        $boolValue = $this->applyRules($boolValue, $rules);

        // Applies the output filters
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($boolValue, $filters);
        if (!is_bool($result)) {
            throw new InvalidArgumentException(__('Expected boolean value after filtering'));
        }

        return $result;
    }

    /**
     * Applies the validation rules
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(bool $value, array $rules): bool
    {
        // Rule filter: applies filters first
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_bool($result)) {
                throw new InvalidArgumentException(__('Expected boolean value after filtering'));
            }
            $value = $result;
        }

        // Rule true_only: must be true
        if (isset($rules['true_only']) && $rules['true_only'] === true && !$value) {
            throw new InvalidArgumentException(__('Value must be true'));
        }

        // Rule false_only: must be false
        if (isset($rules['false_only']) && $rules['false_only'] === true && $value) {
            throw new InvalidArgumentException(__('Value must be false'));
        }

        return $value;
    }
}
