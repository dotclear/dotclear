<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;
use Dotclear\Helper\Validator\Exception\SchemaException;
use Dotclear\Helper\Validator\Exception\ValidationException;
use Dotclear\Helper\Validator\Type\TypeInterface;
use InvalidArgumentException;

/**
 * Generic validator
 *
 * Validates and filters data against a schema.
 * Supports both ArrayObject and array.
 *
 * @phpstan-type TSchema array<string, array{type?: string, default?: mixed, required?: bool, nullable?: bool, validator?: TypeInterface, rules?: array<string, mixed>, filters?: array<string|callable>}>
 */
class Validator
{
    use ArrayObjectTrait;

    /**
     * @var array<string, mixed>|ArrayObject<string, mixed>|null
     */
    private array|ArrayObject|null $validated = null;

    /**
     * @var array<string, string>
     */
    private array $errors = [];

    /**
     * Typed validators
     *
     * @var array<string, TypeInterface>
     */
    private static array $typeValidators = [];

    /**
     * @var bool true if the input data was an ArrayObject
     */
    private bool $inputWasArrayObject;

    /**
     * Do not use directly, use ::create() instead
     *
     * @param TSchema                                           $schema
     * @param array<string, mixed>|ArrayObject<string, mixed>   $data
     */
    protected function __construct(private array $schema, private array|ArrayObject $data)
    {
        $this->inputWasArrayObject = self::isArrayObject($this->data);
    }

    /**
     * Nouveau validateur
     *
     * @param TSchema                                           $schema
     * @param array<string, mixed>|ArrayObject<string, mixed>   $data
     */
    public static function create(
        array $schema,
        array|ArrayObject $data = []
    ): self {
        return new self($schema, $data);
    }

    /**
     * New validator from a superglobal array
     *
     * @param TSchema   $schema
     * @param string    $source SUPER_GLOBAL constante
     */
    public static function fromSuperGlobal(
        array $schema,
        string $source = 'REQUEST'
    ): self {
        $data = match ($source) {
            'GET'    => $_GET,
            'POST'   => $_POST,
            'COOKIE' => $_COOKIE,
            'SERVER' => $_SERVER,
            'FILES'  => $_FILES,
            'ENV'    => $_ENV,
            default  => $_REQUEST,
        };

        /* @var array<string, mixed>|ArrayObject<string, mixed> $data */
        // @phpstan-ignore argument.type (superglobals are array<mixed> but we treat them as array<string, mixed>)
        return new self($schema, $data);
    }

    /**
     * Creates a validator that returns an ArrayObject
     *
     * @param TSchema                                           $schema
     * @param array<string, mixed>|ArrayObject<string, mixed>   $data
     */
    public static function createAsArrayObject(
        array $schema,
        array|ArrayObject $data = []
    ): self {
        $validator                      = new self($schema, $data);
        $validator->inputWasArrayObject = true;

        return $validator;
    }

    /**
     * Validates all data against the schema
     *
     * @return array<string, mixed>|ArrayObject<string, mixed>
     *
     * @throws ValidationException En cas d'erreurs de validation
     */
    public function validate(): array|ArrayObject
    {
        $this->validated = $this->inputWasArrayObject ? new ArrayObject() : [];
        $this->errors    = [];

        foreach ($this->schema as $name => $config) {
            try {
                $validatedValue         = $this->validateField($name, $config);
                $this->validated[$name] = $validatedValue;
            } catch (InvalidArgumentException $e) {
                $this->errors[$name] = $e->getMessage();
                if (array_key_exists('default', $config) && ($config['required'] ?? false) !== true) {
                    try {
                        $this->validated[$name] = $this->validateDefault($config);
                    } catch (InvalidArgumentException $defaultException) {
                        $this->validated[$name] = $config['default'];
                        $this->errors[$name]    = $defaultException->getMessage();
                    }
                }
            }
        }

        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }

        return $this->validated;
    }

    /**
     * Validates and returns all data (without exception)
     *
     * @return array{validated: array<string, mixed>|ArrayObject<string, mixed>, errors: array<string, string>}
     */
    public function validateSafe(): array
    {
        try {
            $validated = $this->validate();

            return [
                'validated' => $validated,
                'errors'    => [],
            ];
        } catch (ValidationException $validationException) {
            /** @var array<string, mixed>|ArrayObject<string, mixed> $validated */
            $validated = $this->validated ?? ($this->inputWasArrayObject ? new ArrayObject() : []);

            return [
                'validated' => $validated,
                'errors'    => $validationException->getErrors(),
            ];
        }
    }

    /**
     * Gets a validated value
     *
     * @throws ValidationException If validation fails
     */
    public function get(string $name): mixed
    {
        if ($this->validated === null) {
            try {
                $this->validate();
            } catch (ValidationException) {
                // An invalid field must not prevent getting another valid one:
                // the valid values are kept in $this->validated, checked below.
            }
        }

        /** @var array<string, mixed>|ArrayObject<string, mixed> $validated */
        $validated = $this->validated;
        if (!self::hasKey($validated, $name)) {
            if (!isset($this->schema[$name])) {
                throw new InvalidArgumentException("Field '$name' is not defined in schema");
            }

            throw new ValidationException($this->errors);
        }

        return self::getValue($validated, $name);
    }

    /**
     * Gets a validated string.
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? string|null : string)
     *
     * @throws ValidationException If validation fails
     * @throws InvalidArgumentException If the type is wrong or null is not allowed
     */
    public function getString(string $name, bool $null_allowed = false): ?string
    {
        $value = $this->getTypedValue($name, 'string', $null_allowed);
        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException("Field '$name' did not return a string");
        }

        return $value;
    }

    /**
     * Alias de getString().
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? string|null : string)
     */
    public function getStr(string $name, bool $null_allowed = false): ?string
    {
        return $this->getString($name, $null_allowed);
    }

    /**
     * Gets a validated integer.
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? int|null : int)
     *
     * @throws ValidationException If validation fails
     * @throws InvalidArgumentException If the type is wrong or null is not allowed
     */
    public function getInt(string $name, bool $null_allowed = false): ?int
    {
        $value = $this->getTypedValue($name, 'int', $null_allowed);
        if ($value !== null && !is_int($value)) {
            throw new InvalidArgumentException("Field '$name' did not return an integer");
        }

        return $value;
    }

    /**
     * Gets a validated float.
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? float|null : float)
     *
     * @throws ValidationException If validation fails
     * @throws InvalidArgumentException If the type is wrong or null is not allowed
     */
    public function getFloat(string $name, bool $null_allowed = false): ?float
    {
        $value = $this->getTypedValue($name, 'float', $null_allowed);
        if ($value !== null && !is_float($value)) {
            throw new InvalidArgumentException("Field '$name' did not return a float");
        }

        return $value;
    }

    /**
     * Gets a validated boolean.
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? bool|null : bool)
     *
     * @throws ValidationException If validation fails
     * @throws InvalidArgumentException If the type is wrong or null is not allowed
     */
    public function getBool(string $name, bool $null_allowed = false): ?bool
    {
        $value = $this->getTypedValue($name, 'bool', $null_allowed);
        if ($value !== null && !is_bool($value)) {
            throw new InvalidArgumentException("Field '$name' did not return a boolean");
        }

        return $value;
    }

    /**
     * Gets a validated array.
     *
     * @param bool $null_allowed True if null may be returned
     *
     * @return ($null_allowed is true ? array<array-key, mixed>|null : array<array-key, mixed>)
     *
     * @throws ValidationException If validation fails
     * @throws InvalidArgumentException If the type is wrong or null is not allowed
     */
    public function getArray(string $name, bool $null_allowed = false): ?array
    {
        $value = $this->getTypedValue($name, 'array', $null_allowed);
        if ($value !== null && !is_array($value)) {
            throw new InvalidArgumentException("Field '$name' did not return an array");
        }

        return $value;
    }

    /**
     * Gets a value, or a fallback if it is not defined
     */
    public function getOr(string $name, mixed $default = null): mixed
    {
        if (!isset($this->schema[$name])) {
            return $default;
        }

        try {
            return $this->get($name);
        } catch (ValidationException) {
            return $default;
        }
    }

    /**
     * Gets all validated values
     *
     * @return array<string, mixed>|ArrayObject<string, mixed>
     */
    public function getAll(): array|ArrayObject
    {
        if ($this->validated === null) {
            $this->validate();
        }

        /** @var array<string, mixed>|ArrayObject<string, mixed> $result */
        $result = $this->validated;

        return $result;
    }

    /**
     * Checks whether a field has errors
     */
    public function hasErrors(?string $name = null): bool
    {
        if ($name === null) {
            return $this->errors !== [];
        }

        return isset($this->errors[$name]);
    }

    /**
     * Gets the errors
     *
     * @return array<string, string>|array{}
     */
    public function getErrors(?string $name = null): array
    {
        if ($name === null) {
            return $this->errors;
        }

        return [$name => $this->errors[$name] ?? ''];
    }

    /**
     * Returns true if the input data was an ArrayObject
     */
    public function isArrayObjectOutput(): bool
    {
        return $this->inputWasArrayObject;
    }

    /**
     * Forces the output type (ArrayObject or array)
     */
    public function setArrayObjectOutput(bool $asArrayObject): void
    {
        $this->inputWasArrayObject = $asArrayObject;
    }

    /**
     * Converts the result to an array
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->validated instanceof ArrayObject) {
            return $this->validated->getArrayCopy();
        }

        /** @var array<string, mixed> $result */
        $result = $this->validated ?? [];

        return $result;
    }

    /**
     * Converts the result to an ArrayObject
     *
     * @return ArrayObject<string, mixed>
     */
    public function toArrayObject(): ArrayObject
    {
        if ($this->validated instanceof ArrayObject) {
            return $this->validated;
        }

        /** @var array<string, mixed> $array */
        $array = $this->validated ?? [];

        return new ArrayObject($array);
    }

    private function getTypedValue(string $name, string $type, bool $null_allowed): mixed
    {
        if (!isset($this->schema[$name])) {
            throw new InvalidArgumentException("Field '$name' is not defined in schema");
        }

        if (($this->schema[$name]['type'] ?? 'mixed') !== $type) {
            throw new InvalidArgumentException(
                sprintf("Field '%s' is not defined as type '%s'", $name, $type)
            );
        }

        $value = $this->get($name);
        if ($value === null && !$null_allowed) {
            throw new InvalidArgumentException("Field '$name' is null but null is not allowed");
        }

        return $value;
    }

    /**
     * Validates a single field
     *
     * @param array<string, mixed> $config
     */
    private function validateField(string $name, array $config): mixed
    {
        // Gets the value from the data
        $hasValue = self::hasKey($this->data, $name);
        $value    = self::getValue($this->data, $name);

        // Type de validation
        /** @var string $type */
        $type    = $config['type']    ?? 'mixed';
        $default = $config['default'] ?? null;
        /** @var array<string, mixed> $rules */
        $rules = $config['rules'] ?? [];
        /** @var array<string|callable> $filters */
        $filters = $config['filters'] ?? [];

        $required = ($config['required'] ?? false) === true;
        $nullable = ($config['nullable'] ?? false) === true;

        if ($nullable && $hasValue && $value === null) {
            return null;
        }

        if ($required && (!$hasValue || $this->isEmptyRequiredValue($value))) {
            throw new InvalidArgumentException(sprintf(__("Field '%s' is required"), $name));
        }

        if ($hasValue && $value === null) {
            if (array_key_exists('default', $config)) {
                $value = $default;
            } else {
                throw new InvalidArgumentException(sprintf(__("Field '%s' cannot be null"), $name));
            }
        }

        // A missing value uses the default value, then goes through filters and rules.
        if (!$hasValue) {
            if (array_key_exists('default', $config)) {
                $value = $default;
            } else {
                $value = null;
            }
        }

        // Uses the custom validator if given
        if (isset($config['validator']) && $config['validator'] instanceof TypeInterface) {
            return $config['validator']->validate($value, $default, $rules, $filters);
        }

        // Validation par type
        $validator = $this->getTypeValidator($type);

        return $validator->validate($value, $default, $rules, $filters);
    }

    /**
     * Validates a default value like any other value of the schema.
     *
     * @param array<string, mixed> $config
     */
    private function validateDefault(array $config): mixed
    {
        $default = $config['default'];
        /** @var string $type */
        $type = $config['type'] ?? 'mixed';
        /** @var array<string, mixed> $rules */
        $rules = $config['rules'] ?? [];
        /** @var array<string|callable> $filters */
        $filters = $config['filters'] ?? [];

        if (isset($config['validator']) && $config['validator'] instanceof TypeInterface) {
            return $config['validator']->validate($default, $default, $rules, $filters);
        }

        $validator = $this->getTypeValidator($type);

        return $validator->validate($default, $default, $rules, $filters);
    }

    private function isEmptyRequiredValue(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return is_array($value) && $value === [];
    }

    /**
     * Gets or creates a type validator
     */
    private function getTypeValidator(string $type): TypeInterface
    {
        if (isset(self::$typeValidators[$type])) {
            /** @var TypeInterface $validator */
            $validator = self::$typeValidators[$type];

            return $validator;
        }

        $className = __NAMESPACE__ . '\\Type\\' . ucfirst($type) . 'Validator';

        if (!class_exists($className)) {
            throw new SchemaException("Unknown validator type '$type'");
        }

        /** @var class-string<TypeInterface> $className */
        /** @var TypeInterface $validator */
        $validator = new $className();

        return self::$typeValidators[$type] = $validator;
    }

    /**
     * Adds a custom type validator
     */
    public static function addTypeValidator(string $type, TypeInterface $validator): void
    {
        // An existing type (built-in or already added) is never replaced
        if (isset(self::$typeValidators[$type]) || self::isBuiltinType($type)) {
            throw new SchemaException("Validator type '$type' already exists and cannot be replaced");
        }

        self::$typeValidators[$type] = $validator;
    }

    /**
     * Removes a custom type validator (built-in types cannot be removed)
     */
    public static function removeTypeValidator(string $type): void
    {
        if (self::isBuiltinType($type)) {
            throw new SchemaException("Built-in validator type '$type' cannot be removed");
        }

        unset(self::$typeValidators[$type]);
    }

    /**
     * Tells whether the type is a built-in one (Type\<Type>Validator class)
     */
    private static function isBuiltinType(string $type): bool
    {
        $className = __NAMESPACE__ . '\\Type\\' . ucfirst($type) . 'Validator';

        return class_exists($className) && is_subclass_of($className, TypeInterface::class);
    }
}
