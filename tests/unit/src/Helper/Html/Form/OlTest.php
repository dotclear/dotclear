<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class OlTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
            $rendered
        );
    }

    public function testWithId(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol('myid');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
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

    public function testWithStart(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();
        $component->start('3');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
            $rendered
        );
        $this->assertStringContainsString(
            'start="3"',
            $rendered
        );
    }

    public function testWithType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();
        $component->type('I');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
            $rendered
        );
        $this->assertStringContainsString(
            'type="I"',
            $rendered
        );
    }

    public function testWithReversed(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();
        $component->reversed(true);

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
            $rendered
        );
        $this->assertStringContainsString(
            'reversed',
            $rendered
        );

        $component->reversed(false);
        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<ol.*?>(?:.*?\n*)?<\/ol>/',
            $rendered
        );
        $this->assertStringNotContainsString(
            'reversed',
            $rendered
        );
    }

    public function testGetDefaultElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();

        $this->assertEquals(
            'ol',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();

        $this->assertEquals(
            \Dotclear\Helper\Html\Form\Ol::class,
            $component->getType()
        );
        $this->assertEquals(
            \Dotclear\Helper\Html\Form\Ol::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol();

        $this->assertEquals(
            'ol',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Ol('my', 'span');

        $this->assertEquals(
            'span',
            $component->getElement()
        );
    }
}
