<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use Dotclear\Helper\Validator\Filter\FilterManager;

/**
 * String validator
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
            throw new InvalidArgumentException(__('Expected string value'));
        }

        $stringValue = (string) $value;

        // Applies the validation rules
        $stringValue = $this->applyRules($stringValue, $rules);

        // Applies the output filters
        /** @var array<string|callable> $filters */
        $result = FilterManager::apply($stringValue, $filters);

        if (!is_string($result)) {
            throw new InvalidArgumentException(__('Expected string value'));
        }

        return $result;
    }

    /**
     * Applies the validation rules
     *
     * @param array<string, mixed> $rules
     */
    private function applyRules(string $value, array $rules): string
    {
        // Rule filter: applies filters first
        if (isset($rules['filter']) && (is_array($rules['filter']) || is_string($rules['filter']))) {
            /** @var string|array<string|callable> $filters */
            $filters = $rules['filter'];

            /** @var array<string|callable> $filters */
            $result = FilterManager::apply($value, $filters);
            if (!is_string($result)) {
                throw new InvalidArgumentException(__('Expected string value'));
            }

            $value = $result;
        }

        // Rule in: value must be in a list
        if (isset($rules['in']) && is_array($rules['in'])) {
            $inList = $rules['in'];
            if (!in_array($value, $inList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        __('Value must be one of: %s'),
                        implode(', ', ValueToString::convertArray($inList))
                    )
                );
            }
        }

        // Rule not_in: value must NOT be in a list
        if (isset($rules['not_in']) && is_array($rules['not_in'])) {
            $notInList = $rules['not_in'];
            if (in_array($value, $notInList, true)) {
                throw new InvalidArgumentException(
                    sprintf(
                        __('Value must not be one of: %s'),
                        implode(', ', ValueToString::convertArray($notInList))
                    )
                );
            }
        }

        // Rule min_length: minimum length of the value
        if (isset($rules['min_length']) && is_int($rules['min_length']) && mb_strlen($value) < $rules['min_length']) {
            throw new InvalidArgumentException(
                sprintf(__('String length must be >= %d'), $rules['min_length'])
            );
        }

        // Rule max_length: maximum length of the value
        if (isset($rules['max_length']) && is_int($rules['max_length']) && mb_strlen($value) > $rules['max_length']) {
            throw new InvalidArgumentException(
                sprintf(__('String length must be <= %d'), $rules['max_length'])
            );
        }

        // Rule length: length between two bounds (inclusive)
        if (isset($rules['length']) && is_array($rules['length']) && count($rules['length']) === 2) {
            [$min, $max] = $rules['length'];
            if (is_int($min) && is_int($max) && (mb_strlen($value) < $min || mb_strlen($value) > $max)) {
                throw new InvalidArgumentException(
                    sprintf(__('String length must be between %d and %d'), $min, $max)
                );
            }
        }

        // Rule regex: matches the regular expression
        if (isset($rules['regex']) && is_string($rules['regex'])) {
            if (!(bool) preg_match($rules['regex'], $value)) {
                throw new InvalidArgumentException(__('String does not match required pattern'));
            }
        }

        // Rule not_empty: not empty
        if (isset($rules['not_empty'])) {
            $notEmpty = $this->isTruthy($rules['not_empty']);
            if ($notEmpty && trim($value) === '') {
                throw new InvalidArgumentException(__('String cannot be empty'));
            }
        }

        // Rule email: valid email
        if (isset($rules['email'])) {
            $isEmail = $this->isTruthy($rules['email']);
            if ($isEmail && !(bool) filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException(__('Invalid email format'));
            }
        }

        // Rule url: valid URL with an allowed scheme (http and https by default, or the given list)
        if (isset($rules['url']) && $rules['url'] !== false) {
            /** @var true|list<non-empty-string> $schemes */
            $schemes = $rules['url'];
            $schemes = $schemes === true ? self::URL_SCHEMES : $schemes;
            if (!(bool) filter_var($value, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException(__('Invalid URL format'));
            }

            $scheme = parse_url($value, PHP_URL_SCHEME);
            if (!is_string($scheme) || !in_array(strtolower($scheme), array_map(strtolower(...), $schemes), true)) {
                throw new InvalidArgumentException(sprintf(__('URL scheme must be one of: %s'), implode(', ', $schemes)));
            }
        }

        // Rule ip: valid IP (v4/v6)
        if (isset($rules['ip'])) {
            $ipVersion = $rules['ip'];
            $filter    = 0;
            if ($ipVersion === 'v6') {
                $filter = FILTER_FLAG_IPV6;
            } elseif ($ipVersion === 'v4') {
                $filter = FILTER_FLAG_IPV4;
            }
            if (!(bool) filter_var($value, FILTER_VALIDATE_IP, $filter)) {
                throw new InvalidArgumentException(__('Invalid IP address format'));
            }
        }

        return $value;
    }

    /**
     * Checks whether a value is truthy (boolean true)
     */
    private function isTruthy(mixed $value): bool
    {
        return (bool) $value;
    }
}
