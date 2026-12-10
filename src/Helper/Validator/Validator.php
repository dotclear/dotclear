<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;
use Dotclear\Helper\Validator\Exception\SchemaException;
use Dotclear\Helper\Validator\Exception\ValidationException;
use Dotclear\Helper\Validator\Type\TypeInterface;
use InvalidArgumentException;

/**
 * Validateur générique
 *
 * Permet de valider et filtrer des données selon un schéma défini.
 * Supporte les ArrayObject et les array.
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
     * Liste des validateurs typés
     *
     * @var array<string, TypeInterface>
     */
    private static array $typeValidators = [];

    /**
     * @var bool true si les données d'entrée étaient un ArrayObject
     */
    private bool $inputWasArrayObject;

    /**
     * Ne pas utiliser directement, mais plutôt ::create()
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
     * Nouveau validateur depuis un tableau superglobals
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
     * Crée un validateur qui retourne un ArrayObject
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
     * Valide toutes les données selon le schema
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
     * Valide et retourne toutes les données (sans exception)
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
     * Récupère une valeur validée
     *
     * @throws ValidationException Si la validation échoue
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
     * Récupère une chaîne validée.
     *
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? string|null : string)
     *
     * @throws ValidationException Si la validation échoue
     * @throws InvalidArgumentException Si le type est incorrect ou que null n'est pas autorisé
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
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? string|null : string)
     */
    public function getStr(string $name, bool $null_allowed = false): ?string
    {
        return $this->getString($name, $null_allowed);
    }

    /**
     * Récupère un entier validé.
     *
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? int|null : int)
     *
     * @throws ValidationException Si la validation échoue
     * @throws InvalidArgumentException Si le type est incorrect ou que null n'est pas autorisé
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
     * Récupère un nombre flottant validé.
     *
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? float|null : float)
     *
     * @throws ValidationException Si la validation échoue
     * @throws InvalidArgumentException Si le type est incorrect ou que null n'est pas autorisé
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
     * Récupère un booléen validé.
     *
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? bool|null : bool)
     *
     * @throws ValidationException Si la validation échoue
     * @throws InvalidArgumentException Si le type est incorrect ou que null n'est pas autorisé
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
     * Récupère un tableau validé.
     *
     * @param bool $null_allowed True si null est autorisé en retour
     *
     * @return ($null_allowed is true ? array<array-key, mixed>|null : array<array-key, mixed>)
     *
     * @throws ValidationException Si la validation échoue
     * @throws InvalidArgumentException Si le type est incorrect ou que null n'est pas autorisé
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
     * Récupère une valeur avec une valeur par défaut si non définie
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
     * Récupère toutes les valeurs validées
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
     * Vérifie si un champ a des erreurs
     */
    public function hasErrors(?string $name = null): bool
    {
        if ($name === null) {
            return $this->errors !== [];
        }

        return isset($this->errors[$name]);
    }

    /**
     * Récupère les erreurs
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
     * Retourne true si les données d'entrée étaient un ArrayObject
     */
    public function isArrayObjectOutput(): bool
    {
        return $this->inputWasArrayObject;
    }

    /**
     * Force le type de sortie (ArrayObject ou array)
     */
    public function setArrayObjectOutput(bool $asArrayObject): void
    {
        $this->inputWasArrayObject = $asArrayObject;
    }

    /**
     * Convertit le résultat en array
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
     * Convertit le résultat en ArrayObject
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
     * Valide un champ individuel
     *
     * @param array<string, mixed> $config
     */
    private function validateField(string $name, array $config): mixed
    {
        // Récupère la valeur depuis les données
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
            throw new InvalidArgumentException("Field '$name' is required");
        }

        if ($hasValue && $value === null) {
            if (array_key_exists('default', $config)) {
                $value = $default;
            } else {
                throw new InvalidArgumentException("Field '$name' cannot be null");
            }
        }

        // Une valeur absente utilise la valeur par défaut, puis passe par les filtres et règles.
        if (!$hasValue) {
            if (array_key_exists('default', $config)) {
                $value = $default;
            } else {
                $value = null;
            }
        }

        // Utilise le validateur personnalisé si fourni
        if (isset($config['validator']) && $config['validator'] instanceof TypeInterface) {
            return $config['validator']->validate($value, $default, $rules, $filters);
        }

        // Validation par type
        $validator = $this->getTypeValidator($type);

        return $validator->validate($value, $default, $rules, $filters);
    }

    /**
     * Valide une valeur par défaut comme les autres valeurs du schéma.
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
     * Récupère ou crée un validateur de type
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
     * Ajoute un validateur de type personnalisé
     */
    public static function addTypeValidator(string $type, TypeInterface $validator): void
    {
        // Un type existant (natif ou déjà ajouté) n'est jamais remplacé
        if (isset(self::$typeValidators[$type]) || self::isBuiltinType($type)) {
            throw new SchemaException("Validator type '$type' already exists and cannot be replaced");
        }

        self::$typeValidators[$type] = $validator;
    }

    /**
     * Retire un validateur de type personnalisé (les types natifs ne peuvent pas être retirés)
     */
    public static function removeTypeValidator(string $type): void
    {
        if (self::isBuiltinType($type)) {
            throw new SchemaException("Built-in validator type '$type' cannot be removed");
        }

        unset(self::$typeValidators[$type]);
    }

    /**
     * Indique si le type est un type natif (classe Type\<Type>Validator)
     */
    private static function isBuiltinType(string $type): bool
    {
        $className = __NAMESPACE__ . '\\Type\\' . ucfirst($type) . 'Validator';

        return class_exists($className) && is_subclass_of($className, TypeInterface::class);
    }
}
