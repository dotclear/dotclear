<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use InvalidArgumentException;

/**
 * Valide une des entrées $_FILES (super globale).
 */
final class UploadedFileValidator implements TypeInterface
{
    public function validate(
        mixed $value,
        mixed $default = null,
        array $rules = [],
        array $filters = []
    ): mixed {
        if ($value === null || $value === '') {
            return $default;
        }

        if ($filters !== []) {
            throw new InvalidArgumentException('Filters cannot be applied to an uploaded file');
        }

        if ($value instanceof ArrayObject) {
            $value = $value->getArrayCopy();
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Expected uploaded file data');
        }

        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
            if (!array_key_exists($key, $value)) {
                throw new InvalidArgumentException(sprintf('Missing uploaded file field "%s"', $key));
            }
        }

        if (!is_string($value['name'])
            || !is_string($value['type'])
            || !is_string($value['tmp_name'])
            || !is_int($value['error'])
            || !is_int($value['size'])
        ) {
            throw new InvalidArgumentException('Invalid uploaded file field types');
        }

        if (array_key_exists('full_path', $value) && !is_string($value['full_path'])) {
            throw new InvalidArgumentException('Invalid uploaded file full_path');
        }

        if ($value['size'] < 0) {
            throw new InvalidArgumentException('Uploaded file size cannot be negative');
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
            throw new InvalidArgumentException('Invalid uploaded file error code');
        }

        foreach ($rules as $rule => $ruleValue) {
            if ($rule !== 'max_size') {
                throw new InvalidArgumentException(sprintf('Unknown uploaded file rule "%s"', $rule));
            }

            if (!is_int($ruleValue) || $ruleValue < 0) {
                throw new InvalidArgumentException('Rule max_size must be a non-negative integer');
            }

            if ($value['size'] > $ruleValue) {
                throw new InvalidArgumentException(sprintf('Uploaded file exceeds maximum size of %d bytes', $ruleValue));
            }
        }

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
}
