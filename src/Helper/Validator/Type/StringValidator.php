<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * Validateur pour les chaînes de caractères
 */
final class StringValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    /**
     * URL schemes allowed by default by the "url" rule.
     *
     * @var list<non-empty-string>
     */
    public const URL_SCHEMES = ['http', 'https'];

    public const RULES = ['filter' => RuleChecker::FILTERS, 'in' => RuleChecker::LIST, 'not_in' => RuleChecker::LIST, 'min_length' => RuleChecker::UINT, 'max_length' => RuleChecker::UINT, 'length' => RuleChecker::INT_PAIR, 'regex' => RuleChecker::REGEX, 'not_empty' => RuleChecker::FLAG, 'email' => RuleChecker::FLAG, 'url' => RuleChecker::URL, 'ip' => RuleChecker::IP];

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'string');

        if ($value === null) {
            return $default;
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException('Expected string value');
        }

        $stringValue = (string) $value;

        // Applique les règles de validation
        $stringValue = $this->applyRules($stringValue, $rules);

        // Applique les filtres de sortie
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($stringValue, $filters);

        if (!is_string($result)) {
            throw new InvalidArgumentException('Expected string value');
        }

        return $result;
    }

    /**
     * Applique les règles de validation
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(string $value, array $rules): string
    {
        // Règle filter : applique des filtres au préalable
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_string($result)) {
                throw new InvalidArgumentException('Expected string value');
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

        // Règle min_length : longueur minimale de la valeur
        if (isset($rules['min_length']) && is_int($rules['min_length']) && mb_strlen($value) < $rules['min_length']) {
            throw new InvalidArgumentException(
                sprintf('String length must be >= %d', $rules['min_length'])
            );
        }

        // Règle max_length : longueur maximale de la valeur
        if (isset($rules['max_length']) && is_int($rules['max_length']) && mb_strlen($value) > $rules['max_length']) {
            throw new InvalidArgumentException(
                sprintf('String length must be <= %d', $rules['max_length'])
            );
        }

        // Règle length : longueur comprise entre deux bornes (comprises)
        if (isset($rules['length']) && is_array($rules['length']) && count($rules['length']) === 2) {
            [$min, $max] = $rules['length'];
            if (is_int($min) && is_int($max) && (mb_strlen($value) < $min || mb_strlen($value) > $max)) {
                throw new InvalidArgumentException(
                    sprintf('String length must be between %d and %d', $min, $max)
                );
            }
        }

        // Règle regex : valide l'expression régulière
        if (isset($rules['regex']) && is_string($rules['regex'])) {
            if (!(bool) preg_match($rules['regex'], $value)) {
                throw new InvalidArgumentException('String does not match required pattern');
            }
        }

        // Règle not_empty : non vide
        if (isset($rules['not_empty'])) {
            $notEmpty = $this->isTruthy($rules['not_empty']);
            if ($notEmpty && trim($value) === '') {
                throw new InvalidArgumentException('String cannot be empty');
            }
        }

        // Règle email : email valide
        if (isset($rules['email'])) {
            $isEmail = $this->isTruthy($rules['email']);
            if ($isEmail && !(bool) filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Invalid email format');
            }
        }

        // Règle url : url valide, avec un schéma autorisé (http et https par défaut, ou la liste donnée)
        if (isset($rules['url']) && $rules['url'] !== false) {
            /** @var true|list<non-empty-string> $schemes */
            $schemes = $rules['url'];
            $schemes = $schemes === true ? self::URL_SCHEMES : $schemes;
            if (!(bool) filter_var($value, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException('Invalid URL format');
            }

            $scheme = parse_url($value, PHP_URL_SCHEME);
            if (!is_string($scheme) || !in_array(strtolower($scheme), array_map(strtolower(...), $schemes), true)) {
                throw new InvalidArgumentException(sprintf('URL scheme must be one of: %s', implode(', ', $schemes)));
            }
        }

        // Règle ip : ip (v4/v6) valide
        if (isset($rules['ip'])) {
            $ipVersion = $rules['ip'];
            $filter    = 0;
            if ($ipVersion === 'v6') {
                $filter = FILTER_FLAG_IPV6;
            } elseif ($ipVersion === 'v4') {
                $filter = FILTER_FLAG_IPV4;
            }
            if (!(bool) filter_var($value, FILTER_VALIDATE_IP, $filter)) {
                throw new InvalidArgumentException('Invalid IP address format');
            }
        }

        return $value;
    }

    /**
     * Vérifie si une valeur est truthy (booléen vrai)
     */
    private function isTruthy(mixed $value): bool
    {
        return (bool) $value;
    }
}
