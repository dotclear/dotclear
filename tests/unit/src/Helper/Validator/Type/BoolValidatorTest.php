<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers BoolValidator
 */
final class BoolValidatorTest extends TestCase
{
    private BoolValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new BoolValidator();
    }

    public function testValidateTrue(): void
    {
        $result = $this->validator->validate(true);
        $this->assertTrue($result);
    }

    public function testValidateFalse(): void
    {
        $result = $this->validator->validate(false);
        $this->assertFalse($result);
    }

    public function testValidateStringTrue(): void
    {
        foreach (['1', 'true', 'yes', 'on', 'y'] as $value) {
            $result = $this->validator->validate($value);
            $this->assertTrue($result, "Failed for value: $value");
        }
    }

    public function testValidateStringFalse(): void
    {
        foreach (['0', 'false', 'no', 'off', 'n'] as $value) {
            $result = $this->validator->validate($value);
            $this->assertFalse($result, "Failed for value: $value");
        }
    }

    public function testValidateInteger(): void
    {
        $this->assertTrue($this->validator->validate(1));
        $this->assertTrue($this->validator->validate(100));
        $this->assertFalse($this->validator->validate(0));
    }

    public function testValidateWithDefault(): void
    {
        $result = $this->validator->validate(null, false);
        $this->assertFalse($result);

        $result = $this->validator->validate(null, true);
        $this->assertTrue($result);
    }

    public function testValidateEmptyString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('');
    }

    public function testValidateNull(): void
    {
        $result = $this->validator->validate(null);
        $this->assertNull($result);
    }

    public function testInvalidBooleanString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('invalid');
    }

    public function testInvalidType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate([]);
    }

    public function testInvalidObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(new \stdClass());
    }

    public function testRuleInTrue(): void
    {
        $result = $this->validator->validate(true, false, ['in' => [true]]);
        $this->assertTrue($result);
    }

    public function testRuleInFalse(): void
    {
        $result = $this->validator->validate(false, false, ['in' => [false]]);
        $this->assertFalse($result);
    }

    public function testRuleTrueOnly(): void
    {
        $result = $this->validator->validate(true, false, ['true_only' => true]);
        $this->assertTrue($result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(false, false, ['true_only' => true]);
    }

    public function testRuleFalseOnly(): void
    {
        $result = $this->validator->validate(false, true, ['false_only' => true]);
        $this->assertFalse($result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(true, false, ['false_only' => true]);
    }

    public function testFilterRuleRunsBeforeBooleanRulesAndReturnsFilteredValue(): void
    {
        $result = $this->validator->validate(
            false,
            null,
            [
                'filter'    => [static fn (mixed $value): bool => $value === false],
                'true_only' => true,
            ]
        );

        $this->assertTrue($result);
    }

    public function testFilterRuleRejectsNonBooleanResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected boolean value after filtering');
        $this->validator->validate(false, null, [
            'filter' => [static fn (mixed $value): int => is_bool($value) ? 1 : 0],
        ]);
    }

    public function testFilterCanChangeTypeToCompatibleBoolean(): void
    {
        $result = $this->validator->validate(1, null, [], [
            static fn (mixed $value): bool => (bool) $value,
        ]);
        $this->assertTrue($result);
    }

    public function testFilterChangingBooleanToIntegerIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected boolean value after filtering');
        $this->validator->validate(true, null, [], [
            static fn (mixed $value): int => (bool) $value ? 1 : 0,
        ]);
    }
}
