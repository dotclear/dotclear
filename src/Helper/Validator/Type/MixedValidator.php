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
    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        $result = $value ?? $default;

        // Applique les filtres
        if ($filters !== []) {
            $result = FilterManager::apply($result, $filters);
        }

        // Applique les règles
        $this->applyRules($result, $rules);

        return $result;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(mixed $value, array $rules): void
    {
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
    }
}
