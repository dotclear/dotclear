<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers FloatValidator
 */
final class FloatValidatorTest extends TestCase
{
    private FloatValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new FloatValidator();
    }

    public function testValidateFloat(): void
    {
        $this->assertSame(3.14, $this->validator->validate(3.14));
        $this->assertSame(0.0, $this->validator->validate(0.0));
        $this->assertSame(-2.5, $this->validator->validate(-2.5));
    }

    public function testValidateNumericString(): void
    {
        $this->assertSame(3.14, $this->validator->validate('3.14'));
        $this->assertSame(-2.5, $this->validator->validate('-2.5'));
    }

    public function testValidateDecimalComma(): void
    {
        $this->assertSame(1.5, $this->validator->validate('1,5'));
        $this->assertSame(-0.25, $this->validator->validate('-0,25'));
        $this->assertSame(0.5, $this->validator->validate(',5'));
        $this->assertSame(3.14, $this->validator->validate(' 3,14 '));
    }

    public function testDecimalCommaWithThousandsSeparatorIsRejected(): void
    {
        foreach (['1,234.5', '1.234,5', '1,2,3', '1,'] as $value) {
            try {
                $this->validator->validate($value);
                $this->fail(sprintf('Expected "%s" to be rejected', $value));
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Expected float value', $exception->getMessage());
            }
        }
    }

    public function testValidateInteger(): void
    {
        $result = $this->validator->validate(42);
        $this->assertSame(42.0, $result);
    }

    public function testValidateWithDefault(): void
    {
        $result = $this->validator->validate(null, 1.5);
        $this->assertSame(1.5, $result);

        $result = $this->validator->validate('', 2.5);
        $this->assertSame(2.5, $result);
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

    public function testInvalidArray(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate([1, 2, 3]);
    }

    public function testRuleMin(): void
    {
        $result = $this->validator->validate(5.5, null, ['min' => 0.0]);
        $this->assertSame(5.5, $result);

        $result = $this->validator->validate(0.0, null, ['min' => 0.0]);
        $this->assertSame(0.0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(-1.0, null, ['min' => 0.0]);
    }

    public function testRuleMax(): void
    {
        $result = $this->validator->validate(5.5, null, ['max' => 10.0]);
        $this->assertSame(5.5, $result);

        $result = $this->validator->validate(10.0, null, ['max' => 10.0]);
        $this->assertSame(10.0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(11.0, null, ['max' => 10.0]);
    }

    public function testRuleRange(): void
    {
        $result = $this->validator->validate(5.5, null, ['range' => [0.0, 10.0]]);
        $this->assertSame(5.5, $result);

        $result = $this->validator->validate(0.0, null, ['range' => [0.0, 10.0]]);
        $this->assertSame(0.0, $result);

        $result = $this->validator->validate(10.0, null, ['range' => [0.0, 10.0]]);
        $this->assertSame(10.0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(-1.0, null, ['range' => [0.0, 10.0]]);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(11.0, null, ['range' => [0.0, 10.0]]);
    }

    public function testRuleIn(): void
    {
        $result = $this->validator->validate(1.0, null, ['in' => [1.0, 2.0, 3.0]]);
        $this->assertSame(1.0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(4.0, null, ['in' => [1.0, 2.0, 3.0]]);
    }

    public function testRuleNotIn(): void
    {
        $result = $this->validator->validate(4.0, null, ['not_in' => [1.0, 2.0, 3.0]]);
        $this->assertSame(4.0, $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(1.0, null, ['not_in' => [1.0, 2.0, 3.0]]);
    }

    public function testScientificNotation(): void
    {
        $result = $this->validator->validate('1.5e2');
        $this->assertSame(150.0, $result);
    }

    public function testZeroAsFloat(): void
    {
        $result = $this->validator->validate(0);
        $this->assertSame(0.0, $result);
    }

    public function testFilterRuleRunsBeforeValidationRules(): void
    {
        $result = $this->validator->validate(
            1.5,
            null,
            [
                'filter' => [static fn (mixed $value): float => is_float($value) ? $value * 2 : 0.0],
                'min'    => 3.0,
                'in'     => [3.0],
            ]
        );

        $this->assertSame(3.0, $result);
    }

    public function testNumericStringThatOverflowsToInfinityIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected finite float value');
        $this->validator->validate('1e9999');
    }

    public function testOutputFilterReturningNonFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected float value after filtering');
        $this->validator->validate(1.5, null, [], [
            static fn (mixed $value): int => is_float($value) ? 2 : 0,
        ]);
    }

    public function testOutputFilterReturningInfiniteFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected finite float value');
        $this->validator->validate(1.5, null, [], [
            static fn (mixed $value): float => INF,
        ]);
    }

    public function testFilterRuleRejectsNonFloatResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected float value after filtering');
        $this->validator->validate(1.5, null, [
            'filter' => [static fn (mixed $value): int => is_float($value) ? 2 : 0],
        ]);
    }

    public function testFilterRuleRejectsInfiniteFloatResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected finite float value');
        $this->validator->validate(1.5, null, [
            'filter' => [static fn (mixed $value): float => INF],
        ]);
    }

    public function testInfiniteFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(INF);
    }

    public function testNanFloatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(NAN);
    }

    public function testFilterCanChangeTypeToCompatibleFloat(): void
    {
        $result = $this->validator->validate(3, null, [], [
            static fn (mixed $value): float => is_numeric($value) ? (float) $value + 0.14 : 0.0,
        ]);
        $this->assertSame(3.14, $result);
    }

    public function testFilterChangingFloatToIntegerIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected float value after filtering');
        $this->validator->validate(3.14, null, [], [
            static fn (mixed $value): int => is_numeric($value) ? (int) $value : 0,
        ]);
    }
}
