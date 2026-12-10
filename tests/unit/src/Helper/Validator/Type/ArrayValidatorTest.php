<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers ArrayValidator
 */
final class ArrayValidatorTest extends TestCase
{
    private ArrayValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ArrayValidator();
    }

    public function testValidateArray(): void
    {
        $input  = ['a', 'b', 'c'];
        $result = $this->validator->validate($input);
        $this->assertSame(['a', 'b', 'c'], $result);
    }

    public function testValidateEmptyArray(): void
    {
        $result = $this->validator->validate([]);
        $this->assertSame([], $result);
    }

    public function testValidateArrayObject(): void
    {
        $input  = new ArrayObject(['a', 'b', 'c']);
        $result = $this->validator->validate($input);
        $this->assertSame(['a', 'b', 'c'], $result);
    }

    public function testValidateWithDefault(): void
    {
        $result = $this->validator->validate(null, ['default']);
        $this->assertSame(['default'], $result);

        $result = $this->validator->validate('', ['default']);
        $this->assertSame(['default'], $result);
    }

    public function testValidateNull(): void
    {
        $result = $this->validator->validate(null);
        $this->assertNull($result);
    }

    public function testValidateEmptyString(): void
    {
        $result = $this->validator->validate('');
        $this->assertNull($result);
    }

    public function testInvalidType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected array value');
        $this->validator->validate('not an array');
    }

    public function testInvalidObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected array value');
        $this->validator->validate(new \stdClass());
    }

    public function testInvalidInteger(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected array value');
        $this->validator->validate(42);
    }

    public function testRuleMinCount(): void
    {
        $result = $this->validator->validate(['a', 'b', 'c'], null, ['min_count' => 2]);
        $this->assertSame(['a', 'b', 'c'], $result);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Array must have at least 2 elements');
        $this->validator->validate(['a'], null, ['min_count' => 2]);
    }

    public function testRuleMaxCount(): void
    {
        $result = $this->validator->validate(['a', 'b'], null, ['max_count' => 5]);
        $this->assertSame(['a', 'b'], $result);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Array must have at most 5 elements');
        $this->validator->validate(['a', 'b', 'c', 'd', 'e', 'f'], null, ['max_count' => 5]);
    }

    public function testRuleCountRange(): void
    {
        $result = $this->validator->validate(['a', 'b', 'c'], null, ['count' => [2, 5]]);
        $this->assertSame(['a', 'b', 'c'], $result);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Array must have between 2 and 5 elements');
        $this->validator->validate(['a'], null, ['count' => [2, 5]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Array must have between 2 and 5 elements');
        $this->validator->validate(['a', 'b', 'c', 'd', 'e', 'f'], null, ['count' => [2, 5]]);
    }

    public function testRuleIn(): void
    {
        $result = $this->validator->validate(['a', 'b'], null, ['in' => ['a', 'b', 'c', 'd']]);
        $this->assertSame(['a', 'b'], $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(['a', 'e'], null, ['in' => ['a', 'b', 'c', 'd']]);
    }

    public function testRuleNotIn(): void
    {
        $result = $this->validator->validate(['x', 'y'], null, ['not_in' => ['a', 'b', 'c']]);
        $this->assertSame(['x', 'y'], $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(['x', 'a'], null, ['not_in' => ['a', 'b', 'c']]);
    }

    public function testWithTrimFilter(): void
    {
        $result = $this->validator->validate(['  a  ', '  b  '], null, [], ['trim']);
        $this->assertSame(['a', 'b'], $result);
    }

    public function testWithUppercaseFilter(): void
    {
        $result = $this->validator->validate(['hello', 'world'], null, [], ['strtoupper']);
        $this->assertSame(['HELLO', 'WORLD'], $result);
    }

    public function testWithMultipleFilters(): void
    {
        $result = $this->validator->validate(['  Hello  ', '  World  '], null, [], ['trim', 'strtolower']);
        $this->assertSame(['hello', 'world'], $result);
    }

    public function testFilterRuleRunsBeforeArrayRulesAndReturnsFilteredValues(): void
    {
        $result = $this->validator->validate(
            ['A', 'B'],
            null,
            [
                'filter' => ['strtolower'],
                'in'     => ['a', 'b'],
            ]
        );

        $this->assertSame(['a', 'b'], $result);
    }

    public function testArrayObjectWithRules(): void
    {
        $input  = new ArrayObject(['a', 'b', 'c']);
        $result = $this->validator->validate($input, null, ['min_count' => 2]);
        $this->assertSame(['a', 'b', 'c'], $result);
    }

    public function testArrayObjectWithFilters(): void
    {
        $input  = new ArrayObject(['  a  ', '  b  ']);
        $result = $this->validator->validate($input, null, [], ['trim']);
        $this->assertSame(['a', 'b'], $result);
    }

    public function testNumericArray(): void
    {
        $result = $this->validator->validate([1, 2, 3], null, ['min_count' => 1]);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testAssociativeArray(): void
    {
        $result = $this->validator->validate(['key1' => 'val1', 'key2' => 'val2']);
        $this->assertSame(['key1' => 'val1', 'key2' => 'val2'], $result);
    }

    public function testMixedArray(): void
    {
        $result = $this->validator->validate([1, 'two', 3.0, true]);
        $this->assertSame([1, 'two', 3.0, true], $result);
    }
}
