<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur pour les array et ArrayObject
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
            throw new InvalidArgumentException('Expected array value');
        }

        // Applique les règles de validation
        $arrayValue = $this->applyRules($arrayValue, $rules);

        // Applique les filtres de sortie à chaque élément du tableau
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
     * Applique les règles de validation
     *
     * @param array<array-key, mixed> $value
     * @param array<string, mixed> $rules
     *
     * @return array<array-key, mixed>
     */
    private function applyRules(array $value, array $rules): array
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<array-key, mixed> $value */
            $value = array_map(
                fn ($item): mixed => FilterManager::apply($item, $filters),
                $value
            );
        }

        // Règle in : valeur doit être dans une liste (pour le tableau lui-même)
        if (isset($rules['in']) && is_array($rules['in'])) {
            // Pour un tableau, on vérifie si chaque élément est dans la liste
            $inList = $rules['in'];
            foreach ($value as $item) {
                if (!in_array($item, $inList, true)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'All array items must be one of: %s',
                            implode(', ', ValueToString::convertArray($inList))
                        )
                    );
                }
            }
        }

        // Règle not_in : valeur ne doit PAS être dans une liste
        if (isset($rules['not_in']) && is_array($rules['not_in'])) {
            $notInList = $rules['not_in'];
            foreach ($value as $item) {
                if (in_array($item, $notInList, true)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'Array items must not be one of: %s',
                            implode(', ', ValueToString::convertArray($notInList))
                        )
                    );
                }
            }
        }

        // Rgèle min_count : le tableau doit avoir un nb minimum d'éléments
        if (isset($rules['min_count']) && is_int($rules['min_count']) && count($value) < $rules['min_count']) {
            throw new InvalidArgumentException(
                sprintf('Array must have at least %d elements', $rules['min_count'])
            );
        }

        // Rgèle max_count : le tableau doit avoir un nb amximum d'éléments
        if (isset($rules['max_count']) && is_int($rules['max_count']) && count($value) > $rules['max_count']) {
            throw new InvalidArgumentException(
                sprintf('Array must have at most %d elements', $rules['max_count'])
            );
        }

        // Rgèle count : le tableau doit avoir un nb d'éléments compris entre deux bornes (comprises)
        if (isset($rules['count']) && is_array($rules['count']) && count($rules['count']) === 2) {
            [$min, $max] = $rules['count'];
            if (is_int($min) && is_int($max) && (count($value) < $min || count($value) > $max)) {
                throw new InvalidArgumentException(
                    sprintf('Array must have between %d and %d elements', $min, $max)
                );
            }
        }

        return $value;
    }
}
