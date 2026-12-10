<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;
use Dotclear\Helper\Validator\Exception\SchemaException;
use Dotclear\Helper\Validator\Exception\ValidationException;
use Dotclear\Helper\Validator\Type\StringValidator;
use Dotclear\Helper\Validator\Type\TypeInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers Validator
 */
final class ValidatorTest extends TestCase
{
    public function testCreate(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $data      = ['name' => 'John', 'age' => 30];
        $validator = Validator::create($schema, $data);

        $this->assertInstanceOf(Validator::class, $validator);
    }

    public function testCreateWithArrayObject(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $this->assertInstanceOf(Validator::class, $validator);
    }

    public function testCreateWithEmptyData(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'default' => 'default'],
        ];

        $validator = Validator::create($schema, []);
        $this->assertInstanceOf(Validator::class, $validator);
    }

    public function testValidate(): void
    {
        $schema = [
            'name'   => ['type' => 'string'],
            'age'    => ['type' => 'int'],
            'active' => ['type' => 'bool'],
        ];

        $data      = ['name' => 'John', 'age' => 30, 'active' => true];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
        $this->assertSame(true, $result['active']);
    }

    public function testValidateWithArrayObjectInput(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testValidateWithDefaultValues(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'default' => 'Unknown'],
            'age'  => ['type' => 'int', 'default' => 0],
        ];

        $data      = [];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('Unknown', $result['name']);
        $this->assertSame(0, $result['age']);
    }

    public function testValidateWithRules(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'rules' => ['not_empty' => true]],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0, 'max' => 150]],
        ];

        $data      = ['name' => 'John', 'age' => 30];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testValidateWithInvalidRules(): void
    {
        $schema = [
            'age' => ['type' => 'int', 'rules' => ['min' => 0, 'max' => 150]],
        ];

        $data      = ['age' => 200];
        $validator = Validator::create($schema, $data);

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testValidateWithFilters(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'filters' => ['trim', 'strtoupper']],
        ];

        $data      = ['name' => '  john  '];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('JOHN', $result['name']);
    }

    public function testValidateWithCustomValidator(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'validator' => new StringValidator()],
        ];

        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('John', $result['name']);
    }

    public function testValidateWithMissingField(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'default' => 'Unknown'],
        ];

        $data      = [];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertSame('Unknown', $result['name']);
    }

    public function testValidateWithInvalidType(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = ['name' => []];
        $validator = Validator::create($schema, $data);

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testValidateSafe(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0]],
        ];

        $data      = ['name' => 'John', 'age' => -1];
        $validator = Validator::create($schema, $data);

        $result = $validator->validateSafe();

        $this->assertArrayHasKey('validated', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertNotEmpty($result['errors']);
    }

    public function testValidateSafeNoErrors(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $result = $validator->validateSafe();

        $this->assertArrayHasKey('validated', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertEmpty($result['errors']);
    }

    public function testGet(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $data      = ['name' => 'John', 'age' => 30];
        $validator = Validator::create($schema, $data);

        $this->assertSame('John', $validator->get('name'));
        $this->assertSame(30, $validator->get('age'));
    }

    public function testTypedGetters(): void
    {
        $validator = Validator::create(
            [
                'name'    => ['type' => 'string', 'default' => 'Alice'],
                'age'     => ['type' => 'int', 'default' => 42],
                'ratio'   => ['type' => 'float', 'default' => 1.5],
                'active'  => ['type' => 'bool', 'default' => true],
                'options' => ['type' => 'array', 'default' => ['compact' => true]],
            ]
        );

        $this->assertSame('Alice', $validator->getString('name'));
        $this->assertSame('Alice', $validator->getStr('name'));
        $this->assertSame(5, strlen($validator->getStr('name')));
        $this->assertSame(42, $validator->getInt('age'));
        $this->assertSame(43, $validator->getInt('age') + 1);
        $this->assertSame(1.5, $validator->getFloat('ratio'));
        $this->assertTrue($validator->getBool('active'));
        $this->assertSame(['compact' => true], $validator->getArray('options'));
    }

    public function testTypedGetterAllowsNullValue(): void
    {
        $validator = Validator::create(
            ['limit' => ['type' => 'int', 'nullable' => true]],
            ['limit' => null]
        );

        try {
            $validator->getInt('limit');
            $this->fail('Expected InvalidArgumentException for null value');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('null is not allowed', $exception->getMessage());
        }

        $this->assertNull($validator->getInt('limit', true));
    }

    public function testTypedGettersAllowNullForEachSupportedType(): void
    {
        $validator = Validator::create(
            [
                'string' => ['type' => 'string', 'nullable' => true],
                'int'    => ['type' => 'int', 'nullable' => true],
                'float'  => ['type' => 'float', 'nullable' => true],
                'bool'   => ['type' => 'bool', 'nullable' => true],
                'array'  => ['type' => 'array', 'nullable' => true],
            ],
            [
                'string' => null,
                'int'    => null,
                'float'  => null,
                'bool'   => null,
                'array'  => null,
            ]
        );

        $this->assertNull($validator->getString('string', true));
        $this->assertNull($validator->getStr('string', true));
        $this->assertNull($validator->getInt('int', true));
        $this->assertNull($validator->getFloat('float', true));
        $this->assertNull($validator->getBool('bool', true));
        $this->assertNull($validator->getArray('array', true));
    }

    public function testTypedGetterRejectsMismatchedSchemaType(): void
    {
        $validator = Validator::create(
            ['age' => ['type' => 'string', 'default' => '42']]
        );

        $this->expectException(InvalidArgumentException::class);
        $validator->getInt('age');
    }

    public function testTypedGetterRejectsUndefinedField(): void
    {
        $validator = Validator::create([]);

        $this->expectException(InvalidArgumentException::class);
        $validator->getString('missing');
    }

    public function testGetLazyValidation(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $data      = ['name' => 'John', 'age' => 30];
        $validator = Validator::create($schema, $data);

        // Validation is lazy until get() is called
        $this->assertSame('John', $validator->get('name'));
    }

    public function testGetWithDefault(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'default' => 'Unknown'],
        ];

        $data      = [];
        $validator = Validator::create($schema, $data);

        $this->assertSame('Unknown', $validator->get('name'));
    }

    public function testGetUndefinedField(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $this->expectException(InvalidArgumentException::class);
        $validator->get('undefined');
    }

    public function testGetOr(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'default' => null],
        ];

        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $this->assertSame('John', $validator->getOr('name', 'default'));
        // age is defined in schema with default null, so getOr should return null
        $this->assertNull($validator->getOr('age', 'default'));
    }

    public function testGetAll(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $data      = ['name' => 'John', 'age' => 30];
        $validator = Validator::create($schema, $data);

        $result = $validator->getAll();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testGetAllWithArrayObject(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
        ];

        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $result = $validator->getAll();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testHasErrors(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0]],
        ];

        $data      = ['name' => 'John', 'age' => -1];
        $validator = Validator::create($schema, $data);

        try {
            $validator->validate();
        } catch (ValidationException) {
            // expected
        }

        $this->assertTrue($validator->hasErrors());
        $this->assertTrue($validator->hasErrors('age'));
        $this->assertFalse($validator->hasErrors('name'));
    }

    public function testGetErrors(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0]],
        ];

        $data      = ['name' => 'John', 'age' => -1];
        $validator = Validator::create($schema, $data);

        try {
            $validator->validate();
        } catch (ValidationException) {
            // expected
        }

        $errors = $validator->getErrors();
        $this->assertArrayHasKey('age', $errors);
        $this->assertArrayNotHasKey('name', $errors);
    }

    public function testGetErrorsForSpecificField(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0]],
        ];

        $data      = ['name' => 'John', 'age' => -1];
        $validator = Validator::create($schema, $data);

        try {
            $validator->validate();
        } catch (ValidationException) {
            // expected
        }

        $errors = $validator->getErrors('age');
        $this->assertArrayHasKey('age', $errors);
    }

    public function testIsArrayObjectOutput(): void
    {
        $schema = ['name' => ['type' => 'string']];

        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $this->assertTrue($validator->isArrayObjectOutput());
    }

    public function testIsArrayObjectOutputWithArray(): void
    {
        $schema = ['name' => ['type' => 'string']];

        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $this->assertFalse($validator->isArrayObjectOutput());
    }

    public function testSetArrayObjectOutput(): void
    {
        $schema    = ['name' => ['type' => 'string']];
        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $validator->setArrayObjectOutput(true);
        $this->assertTrue($validator->isArrayObjectOutput());

        $validator->setArrayObjectOutput(false);
        $this->assertFalse($validator->isArrayObjectOutput());
    }

    public function testToArray(): void
    {
        $schema    = ['name' => ['type' => 'string']];
        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $validator->validate();
        $result = $validator->toArray();

        $this->assertIsArray($result);
        $this->assertSame('John', $result['name']);
    }

    public function testToArrayObject(): void
    {
        $schema    = ['name' => ['type' => 'string']];
        $data      = ['name' => 'John'];
        $validator = Validator::create($schema, $data);

        $validator->validate();
        $result = $validator->toArrayObject();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testCreateAsArrayObject(): void
    {
        $schema    = ['name' => ['type' => 'string']];
        $data      = ['name' => 'John'];
        $validator = Validator::createAsArrayObject($schema, $data);

        $this->assertTrue($validator->isArrayObjectOutput());

        $result = $validator->validate();
        $this->assertInstanceOf(ArrayObject::class, $result);
    }

    public function testAddTypeValidator(): void
    {
        $customValidator = new StringValidator();
        Validator::addTypeValidator('custom', $customValidator);

        try {
            $schema    = ['name' => ['type' => 'custom']];
            $data      = ['name' => 'John'];
            $validator = Validator::create($schema, $data);

            $result = $validator->validate();
            $this->assertSame('John', $result['name']);

            // A registered type cannot be replaced
            $this->expectException(SchemaException::class);
            Validator::addTypeValidator('custom', new StringValidator());
        } finally {
            Validator::removeTypeValidator('custom');
        }
    }

    public function testBuiltinTypeCannotBeReplacedOrRemoved(): void
    {
        foreach (['string', 'String', 'int', 'uploadedFile'] as $type) {
            try {
                Validator::addTypeValidator($type, new StringValidator());
                $this->fail(sprintf('Expected built-in type "%s" replacement to be rejected', $type));
            } catch (SchemaException $exception) {
                $this->assertStringContainsString('cannot be replaced', $exception->getMessage());
            }
        }

        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage("Built-in validator type 'int' cannot be removed");
        Validator::removeTypeValidator('int');
    }

    public function testValidateWithArrayObjectAndRules(): void
    {
        $schema = [
            'name' => ['type' => 'string', 'rules' => ['not_empty' => true]],
        ];

        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testGetWithArrayObject(): void
    {
        $schema    = ['name' => ['type' => 'string']];
        $data      = new ArrayObject(['name' => 'John']);
        $validator = Validator::create($schema, $data);

        $this->assertSame('John', $validator->get('name'));
    }

    public function testValidationExceptionWithErrors(): void
    {
        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0]],
        ];

        $data      = ['name' => 'John', 'age' => -1];
        $validator = Validator::create($schema, $data);

        try {
            $validator->validate();
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            $this->assertArrayHasKey('age', $errors);
        }
    }

    public function testNestedValidationWithDefault(): void
    {
        $schema = [
            'settings' => [
                'type'    => 'array',
                'default' => [],
            ],
        ];

        $data      = [];
        $validator = Validator::create($schema, $data);

        $result = $validator->validate();
        $this->assertSame([], $result['settings']);
    }

    public function testMixedTypesValidation(): void
    {
        $schema = [
            'string_field' => ['type' => 'string'],
            'int_field'    => ['type' => 'int'],
            'bool_field'   => ['type' => 'bool'],
            'float_field'  => ['type' => 'float'],
            'array_field'  => ['type' => 'array'],
            'mixed_field'  => ['type' => 'mixed'],
        ];

        $data = [
            'string_field' => 'hello',
            'int_field'    => 42,
            'bool_field'   => true,
            'float_field'  => 3.14,
            'array_field'  => ['a', 'b'],
            'mixed_field'  => 'anything',
        ];

        $validator = Validator::create($schema, $data);
        $result    = $validator->validate();

        $this->assertSame('hello', $result['string_field']);
        $this->assertSame(42, $result['int_field']);
        $this->assertSame(true, $result['bool_field']);
        $this->assertSame(3.14, $result['float_field']);
        $this->assertSame(['a', 'b'], $result['array_field']);
        $this->assertSame('anything', $result['mixed_field']);
    }

    public function testRequiredFieldMissing(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'required' => true]],
            []
        );

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testRequiredFieldRejectsEmptyString(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'required' => true]],
            ['name' => '']
        );

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testRequiredFieldAcceptsZero(): void
    {
        $validator = Validator::create(
            ['count' => ['type' => 'int', 'required' => true]],
            ['count' => 0]
        );

        $result = $validator->validate();
        $this->assertSame(0, $result['count']);
    }

    public function testNullableFieldAcceptsNull(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'nullable' => true]],
            ['name' => null]
        );

        $result = $validator->validate();
        $this->assertNull($result['name']);
    }

    public function testNonNullableFieldRejectsNull(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string']],
            ['name' => null]
        );

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testInvalidValueUsesValidatedDefault(): void
    {
        $validator = Validator::create(
            ['count' => ['type' => 'int', 'default' => '10', 'rules' => ['min' => 0]]],
            ['count' => -1]
        );

        $result = $validator->validateSafe();
        $this->assertSame(10, $result['validated']['count']);
        $this->assertArrayHasKey('count', $result['errors']);
    }

    public function testUnknownTypeThrowsSchemaException(): void
    {
        $validator = Validator::create(
            ['value' => ['type' => 'intrger']],
            ['value' => 'test']
        );

        // A schema error is a programming error, never a field error
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage("Unknown validator type 'intrger'");
        $validator->validateSafe();
    }

    public function testUnknownRuleThrowsSchemaException(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'rules' => ['max_lenght' => 3]]],
            ['name' => 'abcdef']
        );

        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Unknown rule "max_lenght" for type "string"');
        $validator->validate();
    }

    public function testInvalidRuleValueThrowsSchemaException(): void
    {
        $validator = Validator::create(
            ['age' => ['type' => 'int', 'rules' => ['max' => '10']]],
            ['age' => '50']
        );

        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Invalid value for rule "max" of type "int"');
        $validator->getOr('age', 0);
    }

    public function testGetValidFieldDespiteAnotherInvalidField(): void
    {
        $schema = [
            'age'  => ['type' => 'int'],
            'name' => ['type' => 'string', 'required' => true],
        ];

        // First call, without a previous validate()
        $this->assertSame(5, Validator::create($schema, ['age' => '5'])->get('age'));
        $this->assertSame(5, Validator::create($schema, ['age' => '5'])->getOr('age', 18));

        // The invalid field still throws
        $validator = Validator::create($schema, ['age' => '5']);
        $this->assertSame('fallback', $validator->getOr('name', 'fallback'));
        $this->expectException(ValidationException::class);
        $validator->get('name');
    }

    public function testUnknownFilterThrowsSchemaException(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'filters' => ['unknown_filter']]],
            ['name' => 'test']
        );

        $this->expectException(SchemaException::class);
        $validator->validate();
    }

    public function testFiltersAreAppliedAfterRules(): void
    {
        $validator = Validator::create(
            [
                'name' => [
                    'type'    => 'string',
                    'filters' => ['trim'],
                    'rules'   => ['max_length' => 15],
                ],
            ],
            ['name' => '  test  ']
        );

        $result = $validator->validate();
        $this->assertSame('test', $result['name']);
    }

    public function testGetOrReturnsFallbackForUndefinedField(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string']],
            ['name' => 'John']
        );

        $this->assertSame('fallback', $validator->getOr('missing', 'fallback'));
    }

    public function testRequiredFieldDoesNotUseDefault(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'required' => true, 'default' => 'Guest']],
            []
        );

        $this->expectException(ValidationException::class);
        $validator->validate();
    }

    public function testValidateSafeRequiredFieldDoesNotUseDefault(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'required' => true, 'default' => 'Guest']],
            []
        );

        $result = $validator->validateSafe();

        $this->assertArrayNotHasKey('name', $result['validated']);
        $this->assertArrayHasKey('name', $result['errors']);
    }

    public function testNullableFieldTakesPriorityOverDefault(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string', 'nullable' => true, 'default' => 'Guest']],
            ['name' => null]
        );

        $result = $validator->validate();
        $this->assertNull($result['name']);
    }

    public function testRequiredAndNullableFieldAcceptsNull(): void
    {
        $validator = Validator::create(
            [
                'name' => [
                    'type'     => 'string',
                    'required' => true,
                    'nullable' => true,
                    'default'  => 'Guest',
                ],
            ],
            ['name' => null]
        );

        $result = $validator->validate();
        $this->assertNull($result['name']);
    }

    public function testGetOrReturnsFallbackAfterValidationFailure(): void
    {
        $validator = Validator::create(
            ['age' => ['type' => 'int', 'rules' => ['min' => 0]]],
            ['age' => -1]
        );

        $this->assertSame(18, $validator->getOr('age', 18));
    }

    public function testFilterOrderIsPreserved(): void
    {
        $validator = Validator::create(
            [
                'name' => [
                    'type'    => 'string',
                    'filters' => [
                        static fn (mixed $value): string => '  ' . (is_scalar($value) ? (string) $value : ''),
                        'trim',
                        'strtoupper',
                    ],
                ],
            ],
            ['name' => 'john']
        );

        $result = $validator->validate();
        $this->assertSame('JOHN', $result['name']);
    }

    public function testFromSuperGlobalSupportsEverySourceAndRequestFallback(): void
    {
        $original = [
            'GET'     => $_GET,
            'POST'    => $_POST,
            'REQUEST' => $_REQUEST,
            'COOKIE'  => $_COOKIE,
            'SERVER'  => $_SERVER,
            'FILES'   => $_FILES,
            'ENV'     => $_ENV,
        ];

        try {
            $_GET     = ['source' => 'get'];
            $_POST    = ['source' => 'post'];
            $_REQUEST = ['source' => 'request'];
            $_COOKIE  = ['source' => 'cookie'];
            $_SERVER  = ['source' => 'server'];
            $_FILES   = ['source' => 'files'];
            $_ENV     = ['source' => 'env'];

            foreach ([
                'GET'    => 'get',
                'POST'   => 'post',
                'COOKIE' => 'cookie',
                'SERVER' => 'server',
                'FILES'  => 'files',
                'ENV'    => 'env',
                'OTHER'  => 'request',
            ] as $source => $expected) {
                $validator = Validator::fromSuperGlobal(
                    ['source' => ['type' => 'string']],
                    $source
                );

                $this->assertSame($expected, $validator->getString('source'));
            }
        } finally {
            $_GET     = $original['GET'];
            $_POST    = $original['POST'];
            $_REQUEST = $original['REQUEST'];
            $_COOKIE  = $original['COOKIE'];
            $_SERVER  = $original['SERVER'];
            $_FILES   = $original['FILES'];
            $_ENV     = $original['ENV'];
        }
    }

    public function testGetAfterSafeValidationThrowsForInvalidField(): void
    {
        $validator = Validator::create(
            ['age' => ['type' => 'int']],
            ['age' => 'not-an-int']
        );

        $result = $validator->validateSafe();
        $this->assertArrayHasKey('age', $result['errors']);

        $this->expectException(ValidationException::class);
        $validator->get('age');
    }

    public function testTypedGettersRejectValuesOfTheWrongRuntimeType(): void
    {
        $identity = new class implements TypeInterface {
            public function validate(
                mixed $value,
                mixed $default = null,
                array $rules = [],
                array $filters = []
            ): mixed {
                return $value;
            }
        };

        $validator = Validator::create(
            [
                'string' => ['type' => 'string', 'validator' => $identity],
                'int'    => ['type' => 'int', 'validator' => $identity],
                'float'  => ['type' => 'float', 'validator' => $identity],
                'bool'   => ['type' => 'bool', 'validator' => $identity],
                'array'  => ['type' => 'array', 'validator' => $identity],
            ],
            [
                'string' => 42,
                'int'    => '42',
                'float'  => 42,
                'bool'   => 1,
                'array'  => 'not-array',
            ]
        );

        $validator->validate();

        foreach ([
            'string' => fn () => $validator->getString('string'),
            'int'    => fn () => $validator->getInt('int'),
            'float'  => fn () => $validator->getFloat('float'),
            'bool'   => fn () => $validator->getBool('bool'),
            'array'  => fn () => $validator->getArray('array'),
        ] as $type => $getter) {
            try {
                $getter();
                $this->fail(sprintf('Expected %s getter to reject invalid runtime type', $type));
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('did not return', $exception->getMessage());
            }
        }
    }

    public function testToArrayObjectReturnsExistingArrayObject(): void
    {
        $validator = Validator::createAsArrayObject(
            ['name' => ['type' => 'string']],
            ['name' => 'John']
        );
        $validated = $validator->validate();

        $this->assertSame($validated, $validator->toArrayObject());
    }

    public function testConversionsBeforeValidationReturnEmptyContainers(): void
    {
        $validator = Validator::create(['name' => ['type' => 'string']]);

        $this->assertSame([], $validator->toArray());
        $this->assertSame([], $validator->toArrayObject()->getArrayCopy());
    }

    public function testNullValueUsesConfiguredDefault(): void
    {
        $validator = Validator::create(
            ['count' => ['type' => 'int', 'default' => 7]],
            ['count' => null]
        );

        $this->assertSame(7, $validator->getInt('count'));
    }

    public function testAbsentOptionalFieldWithoutDefaultResolvesToNull(): void
    {
        $validator = Validator::create(
            ['name' => ['type' => 'string']],
            []
        );

        $this->assertNull($validator->getString('name', true));
    }

    public function testInvalidCustomDefaultIsPreservedAndReported(): void
    {
        $rejectInvalidValues = new class implements TypeInterface {
            public function validate(
                mixed $value,
                mixed $default = null,
                array $rules = [],
                array $filters = []
            ): mixed {
                if ($value === 'invalid' || $value === 'invalid-default') {
                    throw new InvalidArgumentException('Custom value rejected');
                }

                return $value;
            }
        };

        $validator = Validator::create(
            [
                'value' => [
                    'type'      => 'string',
                    'default'   => 'invalid-default',
                    'validator' => $rejectInvalidValues,
                ],
            ],
            ['value' => 'invalid']
        );

        $result = $validator->validateSafe();
        $this->assertSame('invalid-default', $result['validated']['value']);
        $this->assertSame('Custom value rejected', $result['errors']['value']);
    }

    public function testRequiredArrayRejectsEmptyArray(): void
    {
        $validator = Validator::create(
            ['items' => ['type' => 'array', 'required' => true]],
            ['items' => []]
        );

        $this->expectException(ValidationException::class);
        $validator->validate();
    }
}
