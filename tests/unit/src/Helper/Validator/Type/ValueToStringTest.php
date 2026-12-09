<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use PHPUnit\Framework\TestCase;

/**
 * @covers ValueToString
 */
final class ValueToStringTest extends TestCase
{
    public function testConvertNull(): void
    {
        $this->assertSame('null', ValueToString::convert(null));
    }

    public function testConvertBoolean(): void
    {
        $this->assertSame('true', ValueToString::convert(true));
        $this->assertSame('false', ValueToString::convert(false));
    }

    public function testConvertInteger(): void
    {
        $this->assertSame('0', ValueToString::convert(0));
        $this->assertSame('42', ValueToString::convert(42));
        $this->assertSame('-10', ValueToString::convert(-10));
    }

    public function testConvertFloat(): void
    {
        $this->assertSame('3.14', ValueToString::convert(3.14));
        $this->assertSame('0', ValueToString::convert(0.0));
        $this->assertSame('-2.5', ValueToString::convert(-2.5));
    }

    public function testConvertString(): void
    {
        $this->assertSame('hello', ValueToString::convert('hello'));
        $this->assertSame('', ValueToString::convert(''));
        $this->assertSame('test', ValueToString::convert('test'));
    }

    public function testConvertArray(): void
    {
        $this->assertSame('array', ValueToString::convert([]));
        $this->assertSame('array', ValueToString::convert([1, 2, 3]));
    }

    public function testConvertObject(): void
    {
        $obj = new class () {
            public function __toString(): string
            {
                return 'custom';
            }
        };
        $this->assertSame('custom', ValueToString::convert($obj));
    }

    public function testConvertArrayOfValues(): void
    {
        $result = ValueToString::convertArray([null, true, false, 42, 'test', []]);
        $this->assertSame(['null', 'true', 'false', '42', 'test', 'array'], $result);
    }

    public function testConvertMixedTypes(): void
    {
        $result = ValueToString::convertArray([
            null,
            true,
            123,
            3.14,
            'string',
            ['array'],
            new \stdClass(),
        ]);

        $this->assertSame('null', $result[0]);
        $this->assertSame('true', $result[1]);
        $this->assertSame('123', $result[2]);
        $this->assertSame('3.14', $result[3]);
        $this->assertSame('string', $result[4]);
        $this->assertSame('array', $result[5]);
        $this->assertSame('object', $result[6]);
    }
}
