<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use Closure;
use InvalidArgumentException;

/**
 * Validates one entry of $_FILES (superglobal).
 */
final readonly class UploadedFileValidator implements TypeInterface
{
    /**
     * Known rules and the expected kind of their value.
     *
     * @var array<string, RuleChecker::*>
     */
    public const RULES = ['no_error_only' => RuleChecker::FLAG, 'max_size' => RuleChecker::UINT];

    /**
     * @var Closure(string): bool
     */
    private Closure $uploadVerifier;

    /**
     * @param Closure(string): bool|null $uploadVerifier Replaces the native upload check, primarily for tests.
     */
    public function __construct(?Closure $uploadVerifier = null)
    {
        $this->uploadVerifier = $uploadVerifier ?? is_uploaded_file(...);
    }

    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        RuleChecker::check($rules, self::RULES, 'uploadedFile');

        if ($value === null || $value === '') {
            return $default;
        }

        if ($filters !== []) {
            throw new InvalidArgumentException(__('Filters cannot be applied to an uploaded file'));
        }

        if ($value instanceof ArrayObject) {
            $value = $value->getArrayCopy();
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException(__('Expected uploaded file data'));
        }

        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
            if (!array_key_exists($key, $value)) {
                throw new InvalidArgumentException(sprintf(__('Missing uploaded file field "%s"'), $key));
            }
        }

        if (!is_string($value['name'])
            || !is_string($value['type'])
            || !is_string($value['tmp_name'])
            || !is_int($value['error'])
            || !is_int($value['size'])
        ) {
            throw new InvalidArgumentException(__('Invalid uploaded file field types'));
        }

        if (array_key_exists('full_path', $value) && !is_string($value['full_path'])) {
            throw new InvalidArgumentException(__('Invalid uploaded file full_path'));
        }

        if ($value['size'] < 0) {
            throw new InvalidArgumentException(__('Uploaded file size cannot be negative'));
        }

        if (!in_array($value['error'], [
            UPLOAD_ERR_OK,
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE,
            UPLOAD_ERR_PARTIAL,
            UPLOAD_ERR_NO_FILE,
            UPLOAD_ERR_NO_TMP_DIR,
            UPLOAD_ERR_CANT_WRITE,
            UPLOAD_ERR_EXTENSION,
        ], true)) {
            throw new InvalidArgumentException(__('Invalid uploaded file error code'));
        }

        if (!(($this->uploadVerifier)($value['tmp_name']))) {
            throw new InvalidArgumentException(__('Invalid uploaded file'));
        }

        // Applies the validation rules

        /**
         * @var array{name: string, type: string, size: int, tmp_name: string, error?: int, full_path: string}  $file
         */
        $file = $value;
        $this->applyRules($file, $rules);

        $validated = [
            'name'     => $value['name'],
            'type'     => $value['type'],
            'tmp_name' => $value['tmp_name'],
            'error'    => $value['error'],
            'size'     => $value['size'],
        ];

        if (array_key_exists('full_path', $value)) {
            $validated['full_path'] = $value['full_path'];
        }

        return $validated;
    }

    /**
     * Applies the validation rules
     *
     * @param array<string, mixed> $value
     * @param array<string, mixed> $rules
     */
    private function applyRules(array $value, array $rules): void
    {
        if (($rules['no_error_only'] ?? false) === true && $value['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException(__('File uploaded with error'));
        }

        // max_size is checked by RuleChecker (non-negative integer)
        if (isset($rules['max_size']) && is_int($rules['max_size']) && $value['size'] > $rules['max_size']) {
            throw new InvalidArgumentException(sprintf(__('Uploaded file exceeds maximum size of %d bytes'), $rules['max_size']));
        }
    }
}
