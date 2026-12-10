<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Array and ArrayObject validator
 */
final class ArrayValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'in' => RuleChecker::LIST, 'not_in' => RuleChecker::LIST, 'min_count' => RuleChecker::UINT, 'max_count' => RuleChecker::UINT, 'count' => RuleChecker::INT_PAIR];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'array');

        if ($value === null || $value === '') {
            return $default;
        }

        if (is_array($value)) {
            $arrayValue = $value;
        } elseif ($value instanceof ArrayObject) {
            $arrayValue = $value->getArrayCopy();
        } else {
            throw new InvalidArgumentException(__('Expected array value'));
        }

        // Applies the validation rules
        $arrayValue = $this->applyRules($arrayValue, $rules);

        // Applies the output filters to each item of the array
        if ($filters !== []) {
            /** @var array<array-key, mixed> $arrayValue */
            $arrayValue = array_map(
                fn ($item): mixed => FilterManager::apply($item, $filters),
                $arrayValue
            );
        }

        return $arrayValue;
    }

    /**
     * Applies the validation rules
     *
     * @param array<array-key, mixed> $value
     * @param array<string, mixed> $rules
     *
     * @return array<array-key, mixed>
     */
    private function applyRules(array $value, array $rules): array
    {
        // Rule filter: applies filters first
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<array-key, mixed> $value */
            $value = array_map(
                fn ($item): mixed => FilterManager::apply($item, $filters),
                $value
            );
        }

        // Rule in: value must be in a list (for the array itself)
        if (isset($rules['in']) && is_array($rules['in'])) {
            // For an array, each item must be in the list
            $inList = $rules['in'];
            foreach ($value as $item) {
                if (!in_array($item, $inList, true)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            __('All array items must be one of: %s'),
                            implode(', ', ValueToString::convertArray($inList))
                        )
                    );
                }
            }
        }

        // Rule not_in: value must NOT be in a list
        if (isset($rules['not_in']) && is_array($rules['not_in'])) {
            $notInList = $rules['not_in'];
            foreach ($value as $item) {
                if (in_array($item, $notInList, true)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            __('Array items must not be one of: %s'),
                            implode(', ', ValueToString::convertArray($notInList))
                        )
                    );
                }
            }
        }

        // Rule min_count: the array must have a minimum number of items
        if (isset($rules['min_count']) && is_int($rules['min_count']) && count($value) < $rules['min_count']) {
            throw new InvalidArgumentException(
                sprintf(__('Array must have at least %d elements'), $rules['min_count'])
            );
        }

        // Rule max_count: the array must have a maximum number of items
        if (isset($rules['max_count']) && is_int($rules['max_count']) && count($value) > $rules['max_count']) {
            throw new InvalidArgumentException(
                sprintf(__('Array must have at most %d elements'), $rules['max_count'])
            );
        }

        // Rule count: the number of items must be between two bounds (inclusive)
        if (isset($rules['count']) && is_array($rules['count']) && count($rules['count']) === 2) {
            [$min, $max] = $rules['count'];
            if (is_int($min) && is_int($max) && (count($value) < $min || count($value) > $max)) {
                throw new InvalidArgumentException(
                    sprintf(__('Array must have between %d and %d elements'), $min, $max)
                );
            }
        }

        return $value;
    }
}
