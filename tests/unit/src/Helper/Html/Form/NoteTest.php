<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class NoteTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note();
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<p.*?>(?:.*?\n*)?<\/p>/',
            $rendered
        );
    }

    public function testWithText(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note();
        $component->text('Here');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<p.*?>Here<\/p>/',
            $rendered
        );
    }

    public function testWithId(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note('myid');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<p.*?>(?:.*?\n*)?<\/p>/',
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
        $component = new \Dotclear\Helper\Html\Form\Note();

        $this->assertSame(
            'p',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note();

        $this->assertSame(
            \Dotclear\Helper\Html\Form\Note::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\Note::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note();

        $this->assertSame(
            'p',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Note('my', 'span');

        $this->assertSame(
            'span',
            $component->getElement()
        );
    }
}
