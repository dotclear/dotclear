<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur pour les booléens
 */
final class BoolValidator implements TypeInterface
{
    /**
     * Liste des valeurs considérées comme vraies
     *
     * @var array<mixed>
     */
    private array $true_values = ['1', 'true', 'yes', 'on', 'y'];

    /**
     * Liste des valeurs considérées comme fausses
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
                throw new InvalidArgumentException('Invalid boolean string value');
            }
        } elseif (is_int($value)) {
            $boolValue = (bool) $value;
        } else {
            throw new InvalidArgumentException('Expected boolean value');
        }

        // Applique les filtres
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($boolValue, $filters);
        if (!is_bool($result)) {
            throw new InvalidArgumentException('Expected boolean value after filtering');
        }

        $boolValue = $result;

        // Applique les règles
        $this->applyRules($boolValue, $rules);

        return $boolValue;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(bool $value, array $rules): void
    {
        // Règle true_only: doit être vrai
        if (isset($rules['true_only']) && $rules['true_only'] === true && !$value) {
            throw new InvalidArgumentException('Value must be true');
        }

        // Règle false_only: doit être faux
        if (isset($rules['false_only']) && $rules['false_only'] === true && $value) {
            throw new InvalidArgumentException('Value must be false');
        }
    }
}
