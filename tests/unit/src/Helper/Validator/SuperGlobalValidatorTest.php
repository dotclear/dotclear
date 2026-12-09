<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;
use Dotclear\Helper\Validator\Type\StringValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers SuperGlobalValidator
 */
final class SuperGlobalValidatorTest extends TestCase
{
    protected function setUp(): void
    {
        // Reset superglobals before each test
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        $_COOKIE  = [];
        $_SERVER  = [];
        $_FILES   = [];
        $_ENV     = [];
    }

    public function testFromGET(): void
    {
        $_GET = ['name' => 'John', 'age' => '30'];

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testFromGETAsArrayObject(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testFromPOST(): void
    {
        $_POST = ['name' => 'John', 'age' => '30'];

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromPOST($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testFromPOSTAsArrayObject(): void
    {
        $_POST = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromPOST($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testFromREQUEST(): void
    {
        $_REQUEST = ['name' => 'John', 'age' => '30'];

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromREQUEST($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testFromREQUESTAsArrayObject(): void
    {
        $_REQUEST = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromREQUEST($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testFromCOOKIE(): void
    {
        $_COOKIE = ['theme' => 'dark', 'lang' => 'fr'];

        $schema = [
            'theme' => ['type' => 'string'],
            'lang'  => ['type' => 'string'],
        ];

        $validator = SuperGlobalValidator::fromCOOKIE($schema);
        $result    = $validator->validate();

        $this->assertSame('dark', $result['theme']);
        $this->assertSame('fr', $result['lang']);
    }

    public function testFromCOOKIEAsArrayObject(): void
    {
        $_COOKIE = ['theme' => 'dark'];

        $schema = ['theme' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromCOOKIE($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('dark', $result['theme']);
    }

    public function testFromSERVER(): void
    {
        $_SERVER = [
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST'      => 'example.com',
        ];

        $schema = [
            'REQUEST_METHOD' => ['type' => 'string'],
            'HTTP_HOST'      => ['type' => 'string'],
        ];

        $validator = SuperGlobalValidator::fromSERVER($schema);
        $result    = $validator->validate();

        $this->assertSame('GET', $result['REQUEST_METHOD']);
        $this->assertSame('example.com', $result['HTTP_HOST']);
    }

    public function testFromSERVERAsArrayObject(): void
    {
        $_SERVER = ['REQUEST_METHOD' => 'GET'];

        $schema = ['REQUEST_METHOD' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromSERVER($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('GET', $result['REQUEST_METHOD']);
    }

    public function testFromFILES(): void
    {
        $_FILES = [
            'upload' => [
                'name'     => 'test.txt',
                'type'     => 'text/plain',
                'size'     => 100,
                'tmp_name' => '/tmp/test.txt',
                'error'    => UPLOAD_ERR_OK,
            ],
        ];

        $schema = [
            'upload' => ['type' => 'array'],
        ];

        $validator = SuperGlobalValidator::fromFILES($schema);
        $result    = $validator->validate();

        $this->assertIsArray($result['upload']);
        $this->assertSame('test.txt', $result['upload']['name']);
    }

    public function testFromFILESAsArrayObject(): void
    {
        $_FILES = [
            'upload' => [
                'name' => 'test.txt',
            ],
        ];

        $schema = ['upload' => ['type' => 'array']];

        $validator = SuperGlobalValidator::fromFILES($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertIsArray($result['upload']);
    }

    public function testFromENV(): void
    {
        $_ENV = ['APP_ENV' => 'testing', 'DEBUG' => 'true'];

        $schema = [
            'APP_ENV' => ['type' => 'string'],
            'DEBUG'   => ['type' => 'bool'],
        ];

        $validator = SuperGlobalValidator::fromENV($schema);
        $result    = $validator->validate();

        $this->assertSame('testing', $result['APP_ENV']);
        $this->assertSame(true, $result['DEBUG']);
    }

    public function testFromENVAsArrayObject(): void
    {
        $_ENV = ['APP_ENV' => 'testing'];

        $schema = ['APP_ENV' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromENV($schema, true);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('testing', $result['APP_ENV']);
    }

    public function testFromArrayObject(): void
    {
        $data = new ArrayObject(['name' => 'John', 'age' => 30]);

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromArrayObject($data, $schema);
        $result    = $validator->validate();

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testFromGETWithDefaultValues(): void
    {
        $_GET = [];

        $schema = [
            'name' => ['type' => 'string', 'default' => 'Guest'],
            'page' => ['type' => 'int', 'default' => 1],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->validate();

        $this->assertSame('Guest', $result['name']);
        $this->assertSame(1, $result['page']);
    }

    public function testFromPOSTWithRules(): void
    {
        $_POST = ['name' => 'John', 'age' => '25'];

        $schema = [
            'name' => ['type' => 'string', 'rules' => ['not_empty' => true]],
            'age'  => ['type' => 'int', 'rules' => ['min' => 0, 'max' => 150]],
        ];

        $validator = SuperGlobalValidator::fromPOST($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(25, $result['age']);
    }

    public function testFromGETWithFilters(): void
    {
        $_GET = ['name' => '  john  '];

        $schema = [
            'name' => ['type' => 'string', 'filters' => ['trim', 'strtoupper']],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->validate();

        $this->assertSame('JOHN', $result['name']);
    }

    public function testFromGETWithCustomValidator(): void
    {
        $_GET = ['name' => 'John'];

        $schema = [
            'name' => ['type' => 'string', 'validator' => new StringValidator()],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
    }

    public function testFromGETWithMissingField(): void
    {
        $_GET = [];

        $schema = [
            'name' => ['type' => 'string', 'default' => 'Guest'],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->validate();

        $this->assertSame('Guest', $result['name']);
    }

    public function testGetMethod(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema);

        $this->assertSame('John', $validator->get('name'));
    }

    public function testGetAllMethod(): void
    {
        $_GET = ['name' => 'John', 'age' => '30'];

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromGET($schema);
        $result    = $validator->getAll();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testToArray(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema);
        $validator->validate();

        $result = $validator->toArray();
        $this->assertIsArray($result);
        $this->assertSame('John', $result['name']);
    }

    public function testToArrayObject(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema);
        $validator->validate();

        $result = $validator->toArrayObject();
        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame('John', $result['name']);
    }

    public function testIsArrayObjectOutput(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema, true);
        $this->assertTrue($validator->isArrayObjectOutput());

        $validator = SuperGlobalValidator::fromGET($schema, false);
        $this->assertFalse($validator->isArrayObjectOutput());
    }

    public function testSetArrayObjectOutput(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema);
        $validator->setArrayObjectOutput(true);
        $this->assertTrue($validator->isArrayObjectOutput());

        $validator->setArrayObjectOutput(false);
        $this->assertFalse($validator->isArrayObjectOutput());
    }

    public function testFromREQUESTWithGetData(): void
    {
        // When both GET and POST are present, REQUEST contains both
        $_GET     = ['name' => 'John'];
        $_POST    = ['age' => '30'];
        $_REQUEST = array_merge($_GET, $_POST);

        $schema = [
            'name' => ['type' => 'string'],
            'age'  => ['type' => 'int'],
        ];

        $validator = SuperGlobalValidator::fromREQUEST($schema);
        $result    = $validator->validate();

        $this->assertSame('John', $result['name']);
        $this->assertSame(30, $result['age']);
    }

    public function testInheritance(): void
    {
        $_GET = ['name' => 'John'];

        $schema = ['name' => ['type' => 'string']];

        $validator = SuperGlobalValidator::fromGET($schema);

        // SuperGlobalValidator extends Validator
        $this->assertInstanceOf(Validator::class, $validator);
        $this->assertInstanceOf(SuperGlobalValidator::class, $validator);
    }
}
