<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class DtTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt();
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<dt.*?>(?:.*?\n*)?<\/dt>/',
            $rendered
        );
    }

    public function testWithText(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt();
        $component->text('Here');

        $rendered = $component->render();

        $this->assertMatchesRegularExpression(
            '/<dt.*?>Here<\/dt>/',
            $rendered
        );
    }

    public function testWithId(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt('myid');
        $rendered  = $component->render();

        $this->assertMatchesRegularExpression(
            '/<dt.*?>(?:.*?\n*)?<\/dt>/',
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
        $component = new \Dotclear\Helper\Html\Form\Dt();

        $this->assertSame(
            'dt',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt();

        $this->assertSame(
            \Dotclear\Helper\Html\Form\Dt::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\Dt::class,
            $component->getType()
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt();

        $this->assertSame(
            'dt',
            $component->getElement()
        );
    }

    public function testGetElementWithOtherElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Dt('my', 'span');

        $this->assertSame(
            'span',
            $component->getElement()
        );
    }
}
