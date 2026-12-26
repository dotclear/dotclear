<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class SingleTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('hr');
        $rendered  = $component->render();

        $this->assertSame(
            '<hr>',
            $rendered
        );
    }

    public function testWithEmptyElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('');
        $rendered  = $component->render();

        $this->assertSame(
            '',
            $rendered
        );
    }

    public function testWithACommonAttribute(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('hr');
        $component->setIdentifier('myid');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<hr.*?>/',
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

    public function testGetDefaultElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('');

        $this->assertSame(
            '',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('');

        $this->assertSame(
            \Dotclear\Helper\Html\Form\Single::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\Single::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('');

        $this->assertSame(
            '',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Single('br');

        $this->assertSame(
            'br',
            $component->getElement()
        );
    }
}
