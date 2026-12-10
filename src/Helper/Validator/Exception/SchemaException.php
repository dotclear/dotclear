<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Exception;

use LogicException;

/**
 * Exception thrown when the validation schema is invalid (programming error).
 *
 * Unlike ValidationException, it is not about the validated data:
 * unknown rule, badly typed rule value, unknown validator type…
 * So it is never turned into a field error.
 */
final class SchemaException extends LogicException
{
}
