<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\WebAuthn\Type;

use Dotclear\Helper\WebAuthn\Type\EnumTrait;
use PHPUnit\Framework\TestCase;

enum EnumTraitStringTester: string
{
    use EnumTrait;

    case FIRST  = 'first';
    case SECOND = 'second';
    case THIRD  = 'third';
}

enum EnumTraitIntTester: int
{
    use EnumTrait;

    case MINUS = -7;
    case ZERO  = 0;
    case PLUS  = 42;
}

enum EnumTraitSingleTester: string
{
    use EnumTrait;

    case ONLY = '';
}

class EnumTraitTest extends TestCase
{
    public function testStringBackedValues(): void
    {
        $this->assertSame(
            ['first', 'second', 'third'],
            EnumTraitStringTester::values()
        );
    }

    public function testIntBackedValues(): void
    {
        $this->assertSame(
            [-7, 0, 42],
            EnumTraitIntTester::values()
        );
    }

    public function testSingleEmptyValue(): void
    {
        $this->assertSame(
            [''],
            EnumTraitSingleTester::values()
        );
    }

    public function testValuesAreAListInDeclarationOrder(): void
    {
        $values = EnumTraitStringTester::values();

        $this->assertSame(range(0, count($values) - 1), array_keys($values));
        $this->assertSame(
            array_map(fn (EnumTraitStringTester $case): string => $case->value, EnumTraitStringTester::cases()),
            $values
        );
    }

    public function testAllCoreTypeEnumsUseTheTrait(): void
    {
        $files = glob(dirname(__DIR__, 6) . '/src/Helper/WebAuthn/Type/*Enum.php');

        $this->assertIsArray($files);
        $this->assertNotCount(0, $files);

        foreach ($files as $file) {
            $enum = 'Dotclear\\Helper\\WebAuthn\\Type\\' . basename($file, '.php');

            $this->assertTrue(enum_exists($enum), $enum);
            $traits = class_uses($enum);

            $this->assertIsArray($traits, $enum);
            $this->assertContains(EnumTrait::class, $traits, $enum);
        }
    }
}
