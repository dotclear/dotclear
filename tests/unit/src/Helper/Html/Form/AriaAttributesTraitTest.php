<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Minimal class exposing AriaAttributesTrait internal state
 */
class AriaAttributesTraitTester
{
    use \Dotclear\Helper\Html\Form\AriaAttributesTrait;

    /**
     * @return array<string, null|bool|string>
     */
    public function state(): array
    {
        return [
            'role'            => $this->role,
            'ariaCurrent'     => $this->ariaCurrent,
            'ariaDescribedby' => $this->ariaDescribedby,
            'ariaDetails'     => $this->ariaDetails,
            'ariaDisabled'    => $this->ariaDisabled,
            'ariaHidden'      => $this->ariaHidden,
            'ariaLabel'       => $this->ariaLabel,
            'ariaLabelledby'  => $this->ariaLabelledby,
        ];
    }
}

class AriaAttributesTraitTest extends TestCase
{
    public function testDefaults(): void
    {
        $tester = new AriaAttributesTraitTester();

        $this->assertSame(
            [
                'role'            => null,
                'ariaCurrent'     => null,
                'ariaDescribedby' => null,
                'ariaDetails'     => null,
                'ariaDisabled'    => null,
                'ariaHidden'      => null,
                'ariaLabel'       => null,
                'ariaLabelledby'  => null,
            ],
            $tester->state()
        );
    }

    public function testSetters(): void
    {
        $tester = new AriaAttributesTraitTester();

        $this->assertSame($tester, $tester->role('navigation'));
        $this->assertSame($tester, $tester->ariaCurrent('step'));
        $this->assertSame($tester, $tester->ariaDescribedby('my-desc'));
        $this->assertSame($tester, $tester->ariaDetails('my-details'));
        $this->assertSame($tester, $tester->ariaDisabled(false));
        $this->assertSame($tester, $tester->ariaHidden(true));
        $this->assertSame($tester, $tester->ariaLabel('my-label'));
        $this->assertSame($tester, $tester->ariaLabelledby('my-title'));

        $this->assertSame(
            [
                'role'            => 'navigation',
                'ariaCurrent'     => 'step',
                'ariaDescribedby' => 'my-desc',
                'ariaDetails'     => 'my-details',
                'ariaDisabled'    => false,
                'ariaHidden'      => true,
                'ariaLabel'       => 'my-label',
                'ariaLabelledby'  => 'my-title',
            ],
            $tester->state()
        );
    }

    public function testSettersOverwrite(): void
    {
        $tester = new AriaAttributesTraitTester();
        $tester
            ->ariaCurrent('page')
            ->ariaCurrent(true)
            ->ariaDetails('my-details')
            ->ariaDetails(null)
            ->ariaLabel('first')
            ->ariaLabel('second')
        ;
        $state = $tester->state();

        $this->assertTrue($state['ariaCurrent']);
        $this->assertNull($state['ariaDetails']);
        $this->assertSame('second', $state['ariaLabel']);
    }

    public function testSettersReturnStaticOnComponent(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span();

        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->role('note'));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaCurrent(true));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaDescribedby('id'));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaDetails(null));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaDisabled(true));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaHidden(true));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaLabel('label'));
        $this->assertInstanceOf(\Dotclear\Helper\Html\Form\Span::class, $component->ariaLabelledby('id'));
    }

    public function testRenderAll(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component
            ->role('note')
            ->ariaCurrent('location')
            ->ariaDescribedby('my-desc')
            ->ariaDetails('my-details')
            ->ariaDisabled(true)
            ->ariaHidden(true)
            ->ariaLabel('my-label')
            ->ariaLabelledby('my-title')
        ;

        $this->assertEquals(
            '<span role="note" aria-current="location" aria-describedby="my-desc" aria-details="my-details" aria-disabled="true" aria-hidden="true" aria-label="my-label" aria-labelledby="my-title">TEXT</span>',
            $component->render()
        );
    }

    public function testRenderAriaCurrentTrue(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component->ariaCurrent(true);

        $this->assertEquals(
            '<span aria-current="true">TEXT</span>',
            $component->render()
        );
    }

    /**
     * @param 'page'|'step'|'location'|'date'|'time' $value
     */
    #[DataProvider('dataProviderAriaCurrentValues')]
    public function testRenderAriaCurrentValues(string $value): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component->ariaCurrent($value);

        $this->assertEquals(
            '<span aria-current="' . $value . '">TEXT</span>',
            $component->render()
        );
    }

    /**
     * @return list<array{0: 'page'|'step'|'location'|'date'|'time'}>
     */
    public static function dataProviderAriaCurrentValues(): array
    {
        return [
            ['page'],
            ['step'],
            ['location'],
            ['date'],
            ['time'],
        ];
    }

    public function testRenderFalseAndEmptyValuesAreOmitted(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component
            ->role('')
            ->ariaCurrent(false)
            ->ariaDisabled(false)
            ->ariaHidden(false)
        ;

        $this->assertEquals(
            '<span>TEXT</span>',
            $component->render()
        );
    }

    public function testRenderAriaDetailsReset(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component
            ->ariaDetails('my-details')
            ->ariaDetails(null)
        ;

        $this->assertEquals(
            '<span>TEXT</span>',
            $component->render()
        );
    }

    public function testRenderEmptyStringAttributesAreKept(): void
    {
        // Unlike role and aria-current, empty string values of these attributes are still rendered
        $component = new \Dotclear\Helper\Html\Form\Span('TEXT');
        $component
            ->ariaDescribedby('')
            ->ariaDetails('')
            ->ariaLabel('')
            ->ariaLabelledby('')
        ;

        $this->assertEquals(
            '<span aria-describedby="" aria-details="" aria-label="" aria-labelledby="">TEXT</span>',
            $component->render()
        );
    }
}
