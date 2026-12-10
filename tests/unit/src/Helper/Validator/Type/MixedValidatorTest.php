<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers MixedValidator
 */
final class MixedValidatorTest extends TestCase
{
    private MixedValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new MixedValidator();
    }

    public function testValidateString(): void
    {
        $result = $this->validator->validate('hello');
        $this->assertSame('hello', $result);
    }

    public function testValidateInteger(): void
    {
        $result = $this->validator->validate(42);
        $this->assertSame(42, $result);
    }

    public function testValidateFloat(): void
    {
        $result = $this->validator->validate(3.14);
        $this->assertSame(3.14, $result);
    }

    public function testValidateBoolean(): void
    {
        $result = $this->validator->validate(true);
        $this->assertSame(true, $result);

        $result = $this->validator->validate(false);
        $this->assertSame(false, $result);
    }

    public function testValidateNull(): void
    {
        $result = $this->validator->validate(null);
        $this->assertNull($result);
    }

    public function testValidateNullWithDefault(): void
    {
        $result = $this->validator->validate(null, 'default');
        $this->assertSame('default', $result);
    }

    public function testValidateEmptyString(): void
    {
        $result = $this->validator->validate('');
        $this->assertSame('', $result);
    }

    public function testValidateEmptyStringWithDefault(): void
    {
        $result = $this->validator->validate('', 'default');
        $this->assertSame('', $result); // Empty string is not null, so default is not used
    }

    public function testValidateArray(): void
    {
        $result = $this->validator->validate(['a', 'b']);
        $this->assertSame(['a', 'b'], $result);
    }

    public function testValidateObject(): void
    {
        $obj       = new \stdClass();
        $obj->prop = 'value';
        $result    = $this->validator->validate($obj);
        $this->assertSame($obj, $result);
    }

    public function testRuleIn(): void
    {
        $result = $this->validator->validate('a', null, ['in' => ['a', 'b', 'c']]);
        $this->assertSame('a', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('d', null, ['in' => ['a', 'b', 'c']]);
    }

    public function testRuleInWithNullValidatesDefault(): void
    {
        $result = $this->validator->validate(null, 'default', ['in' => ['a', 'b', 'c', 'default']]);
        $this->assertSame('default', $result);
    }

    public function testRuleNotIn(): void
    {
        $result = $this->validator->validate('d', null, ['not_in' => ['a', 'b', 'c']]);
        $this->assertSame('d', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('a', null, ['not_in' => ['a', 'b', 'c']]);
    }

    public function testRuleNotInWithNullValidatesDefault(): void
    {
        $result = $this->validator->validate(null, 'default', ['not_in' => ['a', 'b', 'c']]);
        $this->assertSame('default', $result);
    }

    public function testWithTrimFilter(): void
    {
        $result = $this->validator->validate('  hello  ', null, [], ['trim']);
        $this->assertSame('hello', $result);
    }

    public function testWithUppercaseFilter(): void
    {
        $result = $this->validator->validate('hello', null, [], ['strtoupper']);
        $this->assertSame('HELLO', $result);
    }

    public function testWithMultipleFilters(): void
    {
        $result = $this->validator->validate('  Hello  ', null, [], ['trim', 'strtolower']);
        $this->assertSame('hello', $result);
    }

    public function testZeroValue(): void
    {
        $result = $this->validator->validate(0);
        $this->assertSame(0, $result);
    }

    public function testEmptyArray(): void
    {
        $result = $this->validator->validate([]);
        $this->assertSame([], $result);
    }

    public function testFalseValue(): void
    {
        $result = $this->validator->validate(false);
        $this->assertSame(false, $result);
    }

    public function testRuleInWithNumbers(): void
    {
        $result = $this->validator->validate(42, null, ['in' => [42, 43, 44]]);
        $this->assertSame(42, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(45, null, ['in' => [42, 43, 44]]);
    }

    public function testRuleNotInWithNumbers(): void
    {
        $result = $this->validator->validate(45, null, ['not_in' => [42, 43, 44]]);
        $this->assertSame(45, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(42, null, ['not_in' => [42, 43, 44]]);
    }

    public function testFilterRuleRunsBeforeMixedRulesAndReturnsFilteredValue(): void
    {
        $result = $this->validator->validate(
            'HELLO',
            null,
            [
                'filter' => ['strtolower'],
                'in'     => ['hello'],
            ]
        );

        $this->assertSame('hello', $result);
    }
}
