<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;

/**
 * Validateur spécialisé pour les superglobals ($_GET, $_POST, etc.)
 *
 * @phpstan-import-type TSchema from Validator
 */
final class SuperGlobalValidator extends Validator
{
    /**
     * Crée un validateur pour $_GET
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_POST
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_REQUEST
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_COOKIE
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_SERVER
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_FILES
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour $_ENV
     *
     * @param TSchema   $schema
     * @param bool      $asArrayObject  Force le retour en ArrayObject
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
     * Crée un validateur pour un ArrayObject existant
     *
     * @param TSchema                       $schema
     * @param ArrayObject<string, mixed>    $data
     */
    public static function fromArrayObject(
        ArrayObject $data,
        array $schema
    ): self {
        return new self($schema, $data);
    }
}
