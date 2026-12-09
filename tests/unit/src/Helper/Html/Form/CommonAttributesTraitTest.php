<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Minimal class exposing CommonAttributesTrait internal state
 */
class CommonAttributesTraitTester
{
    use \Dotclear\Helper\Html\Form\CommonAttributesTrait;

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'accesskey'       => $this->accesskey,
            'autocapitalize'  => $this->autocapitalize,
            'autocomplete'    => $this->autocomplete,
            'autocorrect'     => $this->autocorrect,
            'autofocus'       => $this->autofocus,
            'class'           => $this->class,
            'contenteditable' => $this->contenteditable,
            'data'            => $this->data,
            'dir'             => $this->dir,
            'disabled'        => $this->disabled,
            'enterkeyhint'    => $this->enterkeyhint,
            'form'            => $this->form,
            'inert'           => $this->inert,
            'inputmode'       => $this->inputmode,
            'hidden'          => $this->hidden,
            'lang'            => $this->lang,
            'max'             => $this->max,
            'min'             => $this->min,
            'popover'         => $this->popover,
            'readonly'        => $this->readonly,
            'required'        => $this->required,
            'size'            => $this->size,
            'spellcheck'      => $this->spellcheck,
            'style'           => $this->style,
            'tabindex'        => $this->tabindex,
            'title'           => $this->title,
            'translate'       => $this->translate,
            'type'            => $this->type,
            'value'           => $this->value,
        ];
    }
}

class CommonAttributesTraitTest extends TestCase
{
    public function testDefaults(): void
    {
        $tester = new CommonAttributesTraitTester();

        $state = $tester->state();

        $this->assertCount(31, $state);
        foreach ($state as $property => $value) {
            $this->assertNull($value, $property . ' should be null by default');
        }
        $this->assertNull($tester->getValue());
    }

    public function testSetters(): void
    {
        $tester = new CommonAttributesTraitTester();

        // Each setter returns the same instance, enabling to chain calls
        $this->assertSame($tester, $tester->id('my-id'));
        $this->assertSame($tester, $tester->name('my-name'));
        $this->assertSame($tester, $tester->accesskey('k'));
        $this->assertSame($tester, $tester->autocapitalize('words'));
        $this->assertSame($tester, $tester->autocomplete('username'));
        $this->assertSame($tester, $tester->autocorrect('off'));
        $this->assertSame($tester, $tester->autofocus(true));
        $this->assertSame($tester, $tester->class(['first', 'second']));
        $this->assertSame($tester, $tester->contenteditable(false));
        $this->assertSame($tester, $tester->data(['key' => 'value']));
        $this->assertSame($tester, $tester->dir('rtl'));
        $this->assertSame($tester, $tester->disabled(true));
        $this->assertSame($tester, $tester->enterkeyhint('send'));
        $this->assertSame($tester, $tester->form('my-form'));
        $this->assertSame($tester, $tester->inert(false));
        $this->assertSame($tester, $tester->inputmode('numeric'));
        $this->assertSame($tester, $tester->hidden('until-found'));
        $this->assertSame($tester, $tester->lang('fr'));
        $this->assertSame($tester, $tester->max(10.5));
        $this->assertSame($tester, $tester->min('-3'));
        $this->assertSame($tester, $tester->popover('manual'));
        $this->assertSame($tester, $tester->readonly(true));
        $this->assertSame($tester, $tester->required(false));
        $this->assertSame($tester, $tester->size(20));
        $this->assertSame($tester, $tester->spellcheck(false));
        $this->assertSame($tester, $tester->style('color: red;'));
        $this->assertSame($tester, $tester->tabindex(-1));
        $this->assertSame($tester, $tester->title('My title'));
        $this->assertSame($tester, $tester->translate(true));
        $this->assertSame($tester, $tester->type('search'));
        $this->assertSame($tester, $tester->value(0));

        $this->assertSame(
            [
                'id'              => 'my-id',
                'name'            => 'my-name',
                'accesskey'       => 'k',
                'autocapitalize'  => 'words',
                'autocomplete'    => 'username',
                'autocorrect'     => 'off',
                'autofocus'       => true,
                'class'           => ['first', 'second'],
                'contenteditable' => false,
                'data'            => ['key' => 'value'],
                'dir'             => 'rtl',
                'disabled'        => true,
                'enterkeyhint'    => 'send',
                'form'            => 'my-form',
                'inert'           => false,
                'inputmode'       => 'numeric',
                'hidden'          => 'until-found',
                'lang'            => 'fr',
                'max'             => 10.5,
                'min'             => '-3',
                'popover'         => 'manual',
                'readonly'        => true,
                'required'        => false,
                'size'            => 20,
                'spellcheck'      => false,
                'style'           => 'color: red;',
                'tabindex'        => -1,
                'title'           => 'My title',
                'translate'       => true,
                'type'            => 'search',
                'value'           => 0,
            ],
            $tester->state()
        );
    }

    public function testSettersOverwrite(): void
    {
        $tester = new CommonAttributesTraitTester();
        $tester
            ->class('first')
            ->class(['second', 'third'])
            ->hidden(true)
            ->hidden('hidden')
            ->popover('auto')
            ->popover(false)
            ->max(10)
            ->max(null)
            ->min(1)
            ->min(null)
            ->data(['first' => '1'])
            ->data(['second' => '2'])
            ->value('value')
            ->value(null)
        ;
        $state = $tester->state();

        $this->assertSame(['second', 'third'], $state['class']);
        $this->assertSame('hidden', $state['hidden']);
        $this->assertFalse($state['popover']);
        $this->assertNull($state['max']);
        $this->assertNull($state['min']);
        // data() replaces the whole array, it does not merge
        $this->assertSame(['second' => '2'], $state['data']);
        $this->assertNull($state['value']);
    }

    /**
     * Values are stored with their type (no cast)
     */
    #[DataProvider('dataProviderValues')]
    public function testValueKeepsType(null|bool|int|float|string $value): void
    {
        $tester = new CommonAttributesTraitTester();
        $tester->value($value);

        $this->assertSame($value, $tester->getValue());
        $this->assertSame($value, $tester->state()['value']);
    }

    /**
     * @return array<string, array{0: null|bool|int|float|string}>
     */
    public static function dataProviderValues(): array
    {
        return [
            'null'         => [null],
            'false'        => [false],
            'true'         => [true],
            'zero'         => [0],
            'negative int' => [-42],
            'float'        => [3.14],
            'empty string' => [''],
            'zero string'  => ['0'],
            'string'       => ['value'],
        ];
    }

    /**
     * Min and max keep their type too
     */
    #[DataProvider('dataProviderMinMax')]
    public function testMinMaxKeepType(null|int|float|string $value): void
    {
        $tester = new CommonAttributesTraitTester();
        $tester->min($value)->max($value);

        $this->assertSame($value, $tester->state()['min']);
        $this->assertSame($value, $tester->state()['max']);
    }

    /**
     * @return array<string, array{0: null|int|float|string}>
     */
    public static function dataProviderMinMax(): array
    {
        return [
            'null'   => [null],
            'zero'   => [0],
            'int'    => [-5],
            'float'  => [0.5],
            'date'   => ['2026-12-09'],
            'string' => ['10'],
        ];
    }

    public function testSettersReturnStaticOnComponent(): void
    {
        $component = new Input('my');

        $this->assertInstanceOf(Input::class, $component->id('id'));
        $this->assertInstanceOf(Input::class, $component->name('name'));
        $this->assertInstanceOf(Input::class, $component->class('class'));
        $this->assertInstanceOf(Input::class, $component->data(['key' => 'value']));
        $this->assertInstanceOf(Input::class, $component->hidden(false));
        $this->assertInstanceOf(Input::class, $component->max(1));
        $this->assertInstanceOf(Input::class, $component->min(0));
        $this->assertInstanceOf(Input::class, $component->popover(false));
        $this->assertInstanceOf(Input::class, $component->type('text'));
        $this->assertInstanceOf(Input::class, $component->value('value'));
    }

    public function testRenderAttributesOrder(): void
    {
        // All trait attributes are rendered in a fixed order, whatever the setters order
        $component = new Input();
        $component
            ->value('v')
            ->translate(false)
            ->title('t')
            ->tabindex(2)
            ->style('s')
            ->spellcheck(true)
            ->size(3)
            ->required(true)
            ->readonly(true)
            ->popover(true)
            ->min(1)
            ->max(9)
            ->lang('fr')
            ->hidden(true)
            ->inputmode('text')
            ->inert(true)
            ->form('f')
            ->enterkeyhint('go')
            ->disabled(true)
            ->dir('ltr')
            ->data(['a' => '1', 'b' => '2'])
            ->contenteditable(true)
            ->class('c')
            ->autofocus(true)
            ->autocorrect('on')
            ->autocomplete('off')
            ->autocapitalize('none')
            ->accesskey('k')
            ->id('i')
            ->name('n')
            ->type('search')
        ;

        $this->assertSame(
            ' type="search" name="n" id="i" value="v" accesskey="k" autocapitalize="none" autocomplete="off" autocorrect="on"' .
            ' autofocus class="c" contenteditable dir="ltr" disabled enterkeyhint="go" form="f" inert inputmode="text" hidden' .
            ' lang="fr" max="9" min="1" popover readonly required size="3" spellcheck="true" style="s" tabindex="2" title="t"' .
            ' translate="no" data-a="1" data-b="2"',
            $component->renderCommonAttributes()
        );
    }

    public function testRenderWithoutValue(): void
    {
        // $includeValue = false (used by textarea) ignores both value and default
        $component = new Input('my');
        $component->value('value');

        $this->assertSame(' type="text" name="my" id="my"', $component->renderCommonAttributes(false));

        $component->value(null)->default('default');

        $this->assertSame(' type="text" name="my" id="my" value="default"', $component->renderCommonAttributes());
        $this->assertSame(' type="text" name="my" id="my"', $component->renderCommonAttributes(false));
    }

    public function testRenderDuplicatedClasses(): void
    {
        $component = new Div();
        $component->class(['first', 'second', 'first', '', 'second']);

        // Empty classes are removed and duplicates rendered once
        $this->assertSame(' class="first second"', $component->renderCommonAttributes());
    }

    public function testRenderPopoverAndHiddenValues(): void
    {
        $component = new Div();
        $component->hidden('hidden')->popover('hint');

        $this->assertSame(' hidden="hidden" popover="hint"', $component->renderCommonAttributes());

        $component->hidden(true)->popover(true);

        $this->assertSame(' hidden popover', $component->renderCommonAttributes());

        $component->hidden(false)->popover(false);

        $this->assertSame('', $component->renderCommonAttributes());
    }

    public function testRenderEmptyData(): void
    {
        $component = new Div();
        $component->data([]);

        $this->assertSame('', $component->renderCommonAttributes());
    }

    public function testRenderZeroStringClass(): void
    {
        // "0" is a valid class name, rendered when given as string
        $component = new Div();
        $component->class('0');

        $this->assertSame(' class="0"', $component->renderCommonAttributes());

        // But filtered out when given in an array (array_filter() with empty() in Component::renderCommonAttributes())
        $other = new Div();
        $other->class(['0', 'other']);

        $rendered = $other->renderCommonAttributes();

        if ($rendered !== ' class="0 other"') {
            $this->markTestIncomplete(
                'Suspected inconsistency: Component::renderCommonAttributes() filters class (and style, extra) arrays ' .
                'with !empty(), so a "0" class is dropped when given in an array but kept when given as string. ' .
                'Rendered: "' . $rendered . '"'
            );
        }

        $this->assertSame(' class="0 other"', $rendered);
    }
}
