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
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['filter' => RuleChecker::FILTERS, 'true_only' => RuleChecker::FLAG, 'false_only' => RuleChecker::FLAG];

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
                throw new InvalidArgumentException('Invalid boolean string value');
            }
        } elseif (is_int($value)) {
            $boolValue = (bool) $value;
        } else {
            throw new InvalidArgumentException('Expected boolean value');
        }

        // Applique les règles de validation
        $boolValue = $this->applyRules($boolValue, $rules);

        // Applique les filtres de sortie
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($boolValue, $filters);
        if (!is_bool($result)) {
            throw new InvalidArgumentException('Expected boolean value after filtering');
        }

        return $result;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(bool $value, array $rules): bool
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_bool($result)) {
                throw new InvalidArgumentException('Expected boolean value after filtering');
            }
            $value = $result;
        }

        // Règle true_only: doit être vrai
        if (isset($rules['true_only']) && $rules['true_only'] === true && !$value) {
            throw new InvalidArgumentException('Value must be true');
        }

        // Règle false_only: doit être faux
        if (isset($rules['false_only']) && $rules['false_only'] === true && $value) {
            throw new InvalidArgumentException('Value must be false');
        }

        return $value;
    }
}
