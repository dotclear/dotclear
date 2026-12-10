<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

/**
 * Base interface of type validators
 */
interface TypeInterface
{
    /**
     * Validates and converts a value
     *
     * @param mixed                     $value      Value to validate
     * @param mixed                     $default    Default value if not defined
     * @param array<string, mixed>      $rules      Validation rules (e.g. ['min' => 0, 'max' => 100])
     * @param array<string|callable>    $filters    Filters to apply (e.g. ['trim', 'strip_tags'])
     *
     * @return mixed Validated and filtered value
     *
     * @throws \InvalidArgumentException If validation fails
     */
    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed;
}
