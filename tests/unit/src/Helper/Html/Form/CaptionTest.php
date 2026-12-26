<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class CaptionTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<caption.*?>(?:.*?\n*)?<\/caption>/',
            $rendered
        );
        $this->assertStringContainsString(
            'My Caption',
            $rendered
        );
    }

    public function testWithText(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption();
        $component->text('My Caption');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<caption.*?>(?:.*?\n*)?<\/caption>/',
            $rendered
        );
        $this->assertStringContainsString(
            'My Caption',
            $rendered
        );
    }

    public function testWithoutText(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption();
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<caption.*?><\/caption>/',
            $rendered
        );
    }

    public function testWithId(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption', 'myid');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<caption.*?>(?:.*?\n*)?<\/caption>/',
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
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption');

        $this->assertSame(
            'caption',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption');

        $this->assertSame(
            \Dotclear\Helper\Html\Form\Caption::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\Caption::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption');

        $this->assertSame(
            'caption',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Caption('My Caption', 'myid', 'span');

        $this->assertSame(
            'span',
            $component->getElement()
        );
    }
}
