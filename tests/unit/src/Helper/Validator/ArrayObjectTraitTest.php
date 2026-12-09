<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @covers ArrayObjectTrait
 */
final class ArrayObjectTraitTest extends TestCase
{
    /** @var ReflectionClass<array|string> */
    private ReflectionClass $reflection;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(ArrayObjectTrait::class);
    }

    private function invokeStaticMethod(string $methodName, mixed ...$args): mixed
    {
        $method = $this->reflection->getMethod($methodName);

        return $method->invoke(null, ...$args);
    }

    public function testToArrayWithArray(): void
    {
        $data   = ['a' => 1, 'b' => 2];
        $result = $this->invokeStaticMethod('toArray', $data);

        $this->assertSame($data, $result);
    }

    public function testToArrayWithArrayObject(): void
    {
        $data   = new ArrayObject(['a' => 1, 'b' => 2]);
        $result = $this->invokeStaticMethod('toArray', $data);

        $this->assertSame(['a' => 1, 'b' => 2], $result);
    }

    public function testToArrayObject(): void
    {
        $data   = ['a' => 1, 'b' => 2];
        $result = $this->invokeStaticMethod('toArrayObject', $data);

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame($data, $result->getArrayCopy());
    }

    public function testIsArrayObjectWithArray(): void
    {
        $this->assertFalse($this->invokeStaticMethod('isArrayObject', ['a' => 1]));
    }

    public function testIsArrayObjectWithArrayObject(): void
    {
        $this->assertTrue($this->invokeStaticMethod('isArrayObject', new ArrayObject()));
    }

    public function testIsArrayObjectWithOtherType(): void
    {
        $this->assertFalse($this->invokeStaticMethod('isArrayObject', null));
        $this->assertFalse($this->invokeStaticMethod('isArrayObject', 'string'));
        $this->assertFalse($this->invokeStaticMethod('isArrayObject', 123));
    }

    public function testGetValueFromArray(): void
    {
        $data   = ['a' => 1, 'b' => 2];
        $result = $this->invokeStaticMethod('getValue', $data, 'a');

        $this->assertSame(1, $result);
    }

    public function testGetValueFromArrayObject(): void
    {
        $data   = new ArrayObject(['a' => 1, 'b' => 2]);
        $result = $this->invokeStaticMethod('getValue', $data, 'a');

        $this->assertSame(1, $result);
    }

    public function testGetValueWithDefault(): void
    {
        $data   = ['a' => 1];
        $result = $this->invokeStaticMethod('getValue', $data, 'nonexistent', 'default');

        $this->assertSame('default', $result);
    }

    public function testGetValueWithNullDefault(): void
    {
        $data   = ['a' => 1];
        $result = $this->invokeStaticMethod('getValue', $data, 'nonexistent');

        $this->assertNull($result);
    }

    public function testSetValueArray(): void
    {
        $data   = ['key' => 'old'];
        $method = $this->reflection->getMethod('setValue');
        $args   = [&$data, 'key', 'value'];
        $method->invokeArgs(null, $args);
        $this->assertSame('value', $data['key']);
    }

    public function testSetValueArrayObject(): void
    {
        $data = new ArrayObject();
        $this->invokeStaticMethod('setValue', $data, 'key', 'value');

        $this->assertSame('value', $data['key']);
    }

    public function testHasKeyArray(): void
    {
        $data = ['a' => 1, 'b' => 2];

        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 'a'));
        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 'b'));
        $this->assertFalse($this->invokeStaticMethod('hasKey', $data, 'c'));
    }

    public function testHasKeyArrayObject(): void
    {
        $data = new ArrayObject(['a' => 1, 'b' => 2]);

        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 'a'));
        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 'b'));
        $this->assertFalse($this->invokeStaticMethod('hasKey', $data, 'c'));
    }

    public function testHasKeyWithNumericKey(): void
    {
        $data = [0 => 'first', 1 => 'second'];

        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 0));
        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 1));
        $this->assertFalse($this->invokeStaticMethod('hasKey', $data, 2));
    }

    public function testGetValueWithNumericKey(): void
    {
        $data   = [0 => 'first', 1 => 'second'];
        $result = $this->invokeStaticMethod('getValue', $data, 0);

        $this->assertSame('first', $result);
    }

    public function testHasKeyArrayObjectWithNullValue(): void
    {
        $data = new ArrayObject(['key' => null]);

        $this->assertTrue($this->invokeStaticMethod('hasKey', $data, 'key'));
    }
}
