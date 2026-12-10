<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Filter;

use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Validator\Exception\SchemaException;

/**
 * Filter manager for validation
 *
 * Filters come in three kinds:
 *
 * - normalisation filters (trim, strtolower, strtoupper, mb_strtolower): they clean the input
 *   value whatever it will be used for, they are safe to apply on input;
 * - markup removal filters (strip_tags, html_clean): they remove text (anything looking like
 *   a tag, e.g. "a <b" becomes "a ") and are not an escaping: the value must still be escaped
 *   on output;
 * - output filters (htmlspecialchars, urlencode, rawurlencode): they prepare the value for a
 *   given context (HTML, URL). Applied on input, the stored value is already transformed: it is
 *   double encoded if escaped again on output, and wrongly encoded if used in another context
 *   (plain text, JSON, SQL…). Keep them for values used right away in that single context;
 *   otherwise validate on input and escape on output (Html::escapeHTML(), Html::escapeURL(), etc.).
 *
 * There is deliberately no addslashes filter: it protects against no injection (SQL, HTML or
 * JavaScript). For the database, use prepared statements or the database handler escaping.
 */
final class FilterManager
{
    /**
     * Built-in filters, which can be neither replaced nor removed.
     *
     * @var list<string>
     */
    public const BUILTIN_FILTERS = [
        'trim',
        'strip_tags',
        'htmlspecialchars',
        'html_clean',
        'strtolower',
        'strtoupper',
        'mb_strtolower',
        'rawurlencode',
        'urlencode',
    ];

    /**
     * Filters
     *
     * @var array<string, FilterInterface|callable>
     */
    private static array $filters = [];

    /**
     * Initializes the default filters
     */
    private static function initializeFilters(): void
    {
        if (self::$filters !== []) {
            return;
        }

        self::$filters = [
            'trim' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? trim($value) : $value;
                }
            },
            'strip_tags' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strip_tags($value) : $value;
                }
            },
            'htmlspecialchars' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : $value;
                }
            },
            'html_clean' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? Html::clean($value) : $value;
                }
            },
            'strtolower' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strtolower($value) : $value;
                }
            },
            'strtoupper' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? strtoupper($value) : $value;
                }
            },
            'mb_strtolower' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? mb_strtolower($value) : $value;
                }
            },
            'rawurlencode' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? rawurlencode($value) : $value;
                }
            },
            'urlencode' => new class () implements FilterInterface {
                public function apply(mixed $value): mixed
                {
                    return is_string($value) ? urlencode($value) : $value;
                }
            },
        ];
    }

    /**
     * Applies one or more filters to a value
     *
     * @param mixed                         $value      Value to filter
     * @param string|array<string|callable> $filters    Filter(s) to apply
     *
     * @return mixed Filtered value
     */
    public static function apply(mixed $value, string|array $filters): mixed
    {
        self::initializeFilters();

        if (is_string($filters)) {
            $filters = [$filters];
        }

        foreach ($filters as $filter) {
            if (is_string($filter)) {
                if (isset(self::$filters[$filter])) {
                    $filterInstance = self::$filters[$filter];
                    if ($filterInstance instanceof FilterInterface) {
                        $value = $filterInstance->apply($value);
                    } else {
                        // $filterInstance is callable here
                        /** @var callable $filterInstance */
                        $value = $filterInstance($value);
                    }
                } else {
                    throw new SchemaException(sprintf('Unknown filter "%s"', $filter));
                }
            } else {
                // $filter is callable here
                /** @var callable $filter */
                $value = $filter($value);
            }
        }

        return $value;
    }

    /**
     * Adds a custom filter
     *
     * @param string                    $name   Filter name
     * @param FilterInterface|callable  $filter Instance de FilterInterface ou callable
     */
    public static function addFilter(string $name, FilterInterface|callable $filter): void
    {
        self::initializeFilters();

        // An existing filter is never replaced: a plugin must not be able to silently change
        // the behaviour of a filter used by the core or by another plugin.
        if (isset(self::$filters[$name])) {
            throw new SchemaException(sprintf('Filter "%s" already exists and cannot be replaced', $name));
        }

        self::$filters[$name] = $filter;
    }

    /**
     * Removes a filter
     */
    public static function removeFilter(string $name): void
    {
        self::initializeFilters();

        // Built-in filters cannot be removed (otherwise they could be replaced)
        if (in_array($name, self::BUILTIN_FILTERS, true)) {
            throw new SchemaException(sprintf('Built-in filter "%s" cannot be removed', $name));
        }

        unset(self::$filters[$name]);
    }

    /**
     * Checks whether a filter exists
     */
    public static function hasFilter(string $name): bool
    {
        self::initializeFilters();

        return isset(self::$filters[$name]);
    }

    /**
     * Gets the list of available filters
     *
     * @return array<int, string>
     */
    public static function getFilters(): array
    {
        self::initializeFilters();

        return array_keys(self::$filters);
    }
}
