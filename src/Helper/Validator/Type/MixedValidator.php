<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur par défaut pour les types non spécifiés
 */
final class MixedValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'in' => RuleChecker::LIST, 'not_in' => RuleChecker::LIST];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'mixed');

        $result = $value ?? $default;

        // Applique les règles de validation
        $result = $this->applyRules($result, $rules);

        // Applique les filtres de sortie
        if ($filters !== []) {
            $result = FilterManager::apply($result, $filters);
        }

        return $result;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(mixed $value, array $rules): mixed
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $value = FilterManager::apply($value, $filters);
        }

        // Règle in : valeur doit être dans une liste
        if (isset($rules['in']) && is_array($rules['in']) && $value !== null) {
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
        if (isset($rules['not_in']) && is_array($rules['not_in']) && $value !== null) {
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

        return $value;
    }
}
