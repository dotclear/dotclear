<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur pour les entiers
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
                throw new InvalidArgumentException('Expected integer value');
            }

            $digits     = ltrim($matches[2], '0');
            $digits     = $digits === '' ? '0' : $digits;
            $normalized = ($matches[1] === '-' ? '-' : '') . $digits;

            $validated = filter_var($normalized, FILTER_VALIDATE_INT);
            if ($validated === false) {
                throw new InvalidArgumentException('Expected integer value');
            }

            $intValue = $validated;
        } else {
            throw new InvalidArgumentException('Expected integer value');
        }

        // Applique les règles de validation
        $intValue = $this->applyRules($intValue, $rules);

        // Applique les filtres de sortie
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($intValue, $filters);
        if (!is_int($result)) {
            throw new InvalidArgumentException('Expected integer value after filtering');
        }

        return $result;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(int $value, array $rules): int
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_int($result)) {
                throw new InvalidArgumentException('Expected integer value after filtering');
            }

            $value = $result;
        }

        // Règle in : valeur doit être dans une liste
        if (isset($rules['in']) && is_array($rules['in'])) {
            $inList = $rules['in'];
            if (!in_array($value, $inList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Value must be one of: %s',
                        implode(', ', ValueToString::convertArray($inList))
                    )
                );
            }
        }

        // Règle not_in : valeur ne doit PAS être dans une liste
        if (isset($rules['not_in']) && is_array($rules['not_in'])) {
            $notInList = $rules['not_in'];
            if (in_array($value, $notInList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Value must not be one of: %s',
                        implode(', ', ValueToString::convertArray($notInList))
                    )
                );
            }
        }

        // Règle min : valeur doit être supérieure ou égale à la valeur minimale fournie
        if (isset($rules['min']) && is_int($rules['min']) && $value < $rules['min']) {
            throw new InvalidArgumentException(
                sprintf('Value must be >= %d', $rules['min'])
            );
        }

        // Règle max : valeur doit être inférieure ou égale à la valeur maximale fournie
        if (isset($rules['max']) && is_int($rules['max']) && $value > $rules['max']) {
            throw new InvalidArgumentException(
                sprintf('Value must be <= %d', $rules['max'])
            );
        }

        // Règle range : valeur doit être comprise entre deux valeurs fournies (bornes incluses)
        if (isset($rules['range']) && is_array($rules['range']) && count($rules['range']) === 2) {
            [$min, $max] = $rules['range'];
            if (is_int($min) && is_int($max) && ($value < $min || $value > $max)) {
                throw new InvalidArgumentException(
                    sprintf('Value must be between %d and %d', $min, $max)
                );
            }
        }

        return $value;
    }
}
