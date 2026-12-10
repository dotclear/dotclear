<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Filter;

/**
 * Base interface of filters
 */
interface FilterInterface
{
    /**
     * Applies the filter to a value
     *
     * @param mixed $value Value to filter
     *
     * @return mixed Filtered value
     */
    public function apply(mixed $value): mixed;
}
