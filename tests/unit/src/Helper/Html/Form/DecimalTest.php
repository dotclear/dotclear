<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use Dotclear\Helper\Html\Form\Decimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test(): void
    {
        $component = new Decimal('my', 0.5, 99.5, 12.75);
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression('/<input type="number".*?>/', $rendered);
        $this->assertStringContainsString('name="my"', $rendered);
        $this->assertStringContainsString('id="my"', $rendered);
        $this->assertStringContainsString('value="12.75"', $rendered);
        $this->assertStringContainsString('min="0.5"', $rendered);
        $this->assertStringContainsString('max="99.5"', $rendered);
        $this->assertStringContainsString('inputmode="decimal"', $rendered);
        $this->assertStringContainsString('step="any"', $rendered);
    }

    public function testDefaults(): void
    {
        $component = new Decimal('my');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression('/<input type="number".*?>/', $rendered);
        $this->assertStringNotContainsString('value=', $rendered);
        $this->assertStringNotContainsString('min=', $rendered);
        $this->assertStringNotContainsString('max=', $rendered);
        // inputmode and step are always set
        $this->assertStringContainsString('inputmode="decimal"', $rendered);
        $this->assertStringContainsString('step="any"', $rendered);
    }

    public function testType(): void
    {
        $component = new Decimal('my');

        // Decimal is an Input component (as Number, Email, …) rendered as an <input> element
        $this->assertSame(\Dotclear\Helper\Html\Form\Input::class, $component->getType());
        $this->assertSame('input', $component->getElement());
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Input::class, $component);
    }

    /**
     * @param array{0: ?float, 1: ?float, 2: ?float}    $args
     * @param list<string>                              $contains
     * @param list<string>                              $absent
     */
    #[DataProvider('dataProviderBounds')]
    public function testBounds(array $args, array $contains, array $absent): void
    {
        $component = new Decimal('my', ...$args);
        $rendered  = $component->render();

        foreach ($contains as $needle) {
            $this->assertStringContainsString($needle, $rendered);
        }
        foreach ($absent as $needle) {
            $this->assertStringNotContainsString($needle, $rendered);
        }
    }

    /**
     * @return array<string, array{0: array{0: ?float, 1: ?float, 2: ?float}, 1: list<string>, 2: list<string>}>
     */
    public static function dataProviderBounds(): array
    {
        return [
            'min only'           => [[0.0, null, null], ['min="0"'], ['max=', 'value=']],
            'max only'           => [[null, 9.99, null], ['max="9.99"'], ['min=', 'value=']],
            'value only'         => [[null, null, 3.14], ['value="3.14"'], ['min=', 'max=']],
            'zero value kept'    => [[null, null, 0.0], ['value="0"'], ['min=', 'max=']],
            'negative bounds'    => [[-10.5, -0.25, -1.5], ['min="-10.5"', 'max="-0.25"', 'value="-1.5"'], []],
            'integer-like float' => [[1.0, 2.0, 1.0], ['min="1"', 'max="2"', 'value="1"'], []],
        ];
    }

    public function testWithLegacyIdArray(): void
    {
        $component = new Decimal(['myname', 'myid'], null, null, 1.5);
        $rendered  = $component->render();

        $this->assertStringContainsString('name="myname"', $rendered);
        $this->assertStringContainsString('id="myid"', $rendered);
        $this->assertStringContainsString('value="1.5"', $rendered);
    }

    public function testOverrideStepAndInputmode(): void
    {
        $component = (new Decimal('my'))
            ->step('0.01')
            ->inputmode('numeric');
        $rendered = $component->render();

        $this->assertStringContainsString('step="0.01"', $rendered);
        $this->assertStringNotContainsString('step="any"', $rendered);
        $this->assertStringContainsString('inputmode="numeric"', $rendered);
        $this->assertStringNotContainsString('inputmode="decimal"', $rendered);
    }

    public function testWithoutNameOrId(): void
    {
        $component = new Decimal();

        $this->assertSame('', $component->render());
    }

    public function testWithoutNameOrIdAndWithAValue(): void
    {
        $component = new Decimal(null, null, null, 50.5);

        $this->assertSame('', $component->render());
    }
}
