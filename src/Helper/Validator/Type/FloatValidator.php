<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur pour les flottants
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

        if (is_float($value)) {
            $floatValue = $value;
            if (!is_finite($floatValue)) {
                throw new InvalidArgumentException('Expected finite float value');
            }
        } elseif (is_numeric($value)) {
            $floatValue = (float) $value;
            if (!is_finite($floatValue)) {
                throw new InvalidArgumentException('Expected finite float value');
            }
        } else {
            throw new InvalidArgumentException('Expected float value');
        }

        // Applique les règles de validation
        $floatValue = $this->applyRules($floatValue, $rules);

        // Applique les filtres de sortie
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($floatValue, $filters);
        if (!is_float($result)) {
            throw new InvalidArgumentException('Expected float value after filtering');
        }

        $floatValue = $result;
        if (!is_finite($floatValue)) {
            throw new InvalidArgumentException('Expected finite float value');
        }

        return $floatValue;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(float $value, array $rules): float
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_float($result)) {
                throw new InvalidArgumentException('Expected float value after filtering');
            }

            $value = $result;
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Expected finite float value');
            }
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
        if (isset($rules['min']) && is_numeric($rules['min']) && $value < $rules['min']) {
            throw new InvalidArgumentException(
                sprintf('Value must be >= %f', $rules['min'])
            );
        }

        // Règle max : valeur doit être inférieure ou égale à la valeur maximale fournie
        if (isset($rules['max']) && is_numeric($rules['max']) && $value > $rules['max']) {
            throw new InvalidArgumentException(
                sprintf('Value must be <= %f', $rules['max'])
            );
        }

        // Règle range : valeur doit être comprise entre deux valeurs fournies (bornes incluses)
        if (isset($rules['range']) && is_array($rules['range']) && count($rules['range']) === 2) {
            [$min, $max] = $rules['range'];
            if (is_numeric($min) && is_numeric($max) && ($value < $min || $value > $max)) {
                throw new InvalidArgumentException(
                    sprintf('Value must be between %f and %f', $min, $max)
                );
            }
        }

        return $value;
    }
}
