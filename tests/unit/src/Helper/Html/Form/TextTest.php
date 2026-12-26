<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class TextTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text(null, 'TEXT');
        $rendered  = $component->render();

        $this->assertSame(
            'TEXT',
            $rendered
        );
    }

    public function testWithACommonAttribute(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text(null, 'TEXT');
        $component->setIdentifier('myid');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<span.*?>(?:.*?\n*)?<\/span>/',
            $rendered
        );
        $this->assertStringNotContainsString(
            'name="myid"',
            $rendered
        );
        $this->assertStringContainsString(
            'id="myid"',
            $rendered
        );
    }

    public function testSetText(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text();

        $this->assertSame($component, $component->text('TEXT'));
        $this->assertSame('TEXT', $component->render());
    }

    public function testGetDefaultElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text();

        $this->assertSame(
            '',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text();

        $this->assertSame(
            \Dotclear\Helper\Html\Form\Text::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\Text::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text();

        $this->assertSame(
            '',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text('span');

        $this->assertSame(
            'span',
            $component->getElement()
        );
    }

    public function testWithItems(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text(null, 'TEXT');
        $component
            ->separator(' - ')
            ->items([
                (new \Dotclear\Helper\Html\Form\Span('FIRST')),
                (new \Dotclear\Helper\Html\Form\Span('SECOND')),
            ]);
        $rendered = $component->render();

        $this->assertSame(
            'TEXT<span>FIRST</span> - <span>SECOND</span>',
            $rendered
        );
    }

    public function testWithItemsAndOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Text('var', 'TEXT');
        $component
            ->separator(' - ')
            ->items([
                (new \Dotclear\Helper\Html\Form\Span('FIRST')),
                (new \Dotclear\Helper\Html\Form\Span('SECOND')),
            ]);
        $rendered = $component->render();

        $this->assertSame(
            '<var>TEXT<span>FIRST</span> - <span>SECOND</span></var>',
            $rendered
        );
    }
}
