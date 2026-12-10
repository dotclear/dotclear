<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers IntValidator
 */
final class IntValidatorTest extends TestCase
{
    private IntValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new IntValidator();
    }

    public function testValidateInteger(): void
    {
        $this->assertSame(42, $this->validator->validate(42));
        $this->assertSame(0, $this->validator->validate(0));
        $this->assertSame(-10, $this->validator->validate(-10));
    }

    public function testValidateNumericString(): void
    {
        $this->assertSame(42, $this->validator->validate('42'));
        $this->assertSame(-10, $this->validator->validate('-10'));
    }

    public function testValidateDigitString(): void
    {
        $this->assertSame(123, $this->validator->validate('123'));
    }

    public function testValidateStringWithLeadingZeroes(): void
    {
        $this->assertSame(8, $this->validator->validate('08'));
        $this->assertSame(7, $this->validator->validate('007'));
        $this->assertSame(-8, $this->validator->validate('-008'));
    }

    public function testValidateStringWithSurroundingWhitespace(): void
    {
        $this->assertSame(5, $this->validator->validate(' 5'));
        $this->assertSame(5, $this->validator->validate(" \t5\n "));
    }

    public function testWhitespaceOnlyStringUsesDefault(): void
    {
        $this->assertSame(9, $this->validator->validate('   ', 9));
    }

    public function testValidateWithDefault(): void
    {
        $result = $this->validator->validate(null, 10);
        $this->assertSame(10, $result);

        $result = $this->validator->validate('', 5);
        $this->assertSame(5, $result);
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
        $this->validator->validate('not a number');
    }

    public function testValidFloat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(3.14);
    }

    public function testInvalidArray(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate([1, 2, 3]);
    }

    public function testRuleMin(): void
    {
        $result = $this->validator->validate(5, null, ['min' => 0]);
        $this->assertSame(5, $result);

        $result = $this->validator->validate(0, null, ['min' => 0]);
        $this->assertSame(0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(-1, null, ['min' => 0]);
    }

    public function testRuleMax(): void
    {
        $result = $this->validator->validate(5, null, ['max' => 10]);
        $this->assertSame(5, $result);

        $result = $this->validator->validate(10, null, ['max' => 10]);
        $this->assertSame(10, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(11, null, ['max' => 10]);
    }

    public function testRuleRange(): void
    {
        $result = $this->validator->validate(5, null, ['range' => [0, 10]]);
        $this->assertSame(5, $result);

        $result = $this->validator->validate(0, null, ['range' => [0, 10]]);
        $this->assertSame(0, $result);

        $result = $this->validator->validate(10, null, ['range' => [0, 10]]);
        $this->assertSame(10, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(-1, null, ['range' => [0, 10]]);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(11, null, ['range' => [0, 10]]);
    }

    public function testRuleIn(): void
    {
        $result = $this->validator->validate(1, null, ['in' => [1, 2, 3]]);
        $this->assertSame(1, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(4, null, ['in' => [1, 2, 3]]);
    }

    public function testRuleNotIn(): void
    {
        $result = $this->validator->validate(4, null, ['not_in' => [1, 2, 3]]);
        $this->assertSame(4, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(1, null, ['not_in' => [1, 2, 3]]);
    }

    public function testWithFilters(): void
    {
        // Les filtres sont généralement inutiles pour les entiers, mais testons quand même
        $result = $this->validator->validate(42, null, [], ['trim']);
        $this->assertSame(42, $result);
    }

    public function testNumericStringWithDecimals(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('42.5');
    }

    public function testDecimalStringsWithWhitespaceOrCommaAreRejected(): void
    {
        foreach ([' 1.5', '1,5'] as $value) {
            try {
                $this->validator->validate($value);
                $this->fail(sprintf('Expected "%s" to be rejected', $value));
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Expected integer value', $exception->getMessage());
            }
        }
    }

    public function testIntegerStringOutsidePhpIntegerRangeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('999999999999999999999999999999');
    }

    public function testFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(42.5);
    }

    public function testZeroString(): void
    {
        $result = $this->validator->validate('0');
        $this->assertSame(0, $result);
    }

    public function testNegativeString(): void
    {
        $result = $this->validator->validate('-42');
        $this->assertSame(-42, $result);
    }

    public function testFilterRuleRunsBeforeValidationRules(): void
    {
        $result = $this->validator->validate(
            2,
            null,
            [
                'filter' => [static fn (mixed $value): int => is_int($value) ? $value * 5 : 0],
                'min'    => 10,
                'in'     => [10],
            ]
        );

        $this->assertSame(10, $result);
    }

    public function testFilterRuleRejectsNonIntegerResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected integer value after filtering');
        $this->validator->validate(5, null, [
            'filter' => [static fn (mixed $value): string => '5'],
        ]);
    }

    public function testFilterCanChangeTypeToCompatibleInteger(): void
    {
        $result = $this->validator->validate('40', null, [], [
            static fn (mixed $value): int => is_scalar($value) ? ((int) $value) + 2 : 0,
        ]);
        $this->assertSame(42, $result);
    }

    public function testFilterChangingIntegerToFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected integer value after filtering');
        $this->validator->validate(42, null, [], [
            static fn (mixed $value): float => is_numeric($value) ? (float) $value : 0.0,
        ]);
    }
}
