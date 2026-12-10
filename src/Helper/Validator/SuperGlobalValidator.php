<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;

/**
 * Validator for superglobals ($_GET, $_POST, etc.)
 *
 * @phpstan-import-type TSchema from Validator
 */
final class SuperGlobalValidator extends Validator
{
    /**
     * Creates a validator for $_GET
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromGET(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_GET;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_POST
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromPOST(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_POST;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_REQUEST
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromREQUEST(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_REQUEST;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_COOKIE
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromCOOKIE(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_COOKIE;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_SERVER
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromSERVER(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_SERVER;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_FILES
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromFILES(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_FILES;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for $_ENV
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Forces an ArrayObject result
     */
    public static function fromENV(
        array $schema,
        bool $asArrayObject = false
    ): self {
        /** @var array<string, mixed> $data */
        $data      = $_ENV;
        $validator = new self($schema, $data);
        if ($asArrayObject) {
            $validator->setArrayObjectOutput(true);
        }

        return $validator;
    }

    /**
     * Creates a validator for an existing ArrayObject
     *
     * @param TSchema                       $schema
     * @param ArrayObject<string, mixed>    $data
     */
    public static function fromArrayObject(
        array $schema,
        ArrayObject $data
    ): self {
        return new self($schema, $data);
    }
}
