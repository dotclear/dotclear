<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class NoneTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\None();
        $rendered  = $component->render();

        $this->assertSame(
            '',
            $rendered
        );
    }

    public function testGetDefaultElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\None();

        $this->assertSame(
            '',
            $component->getDefaultElement()
        );
    }

    public function testGetType(): void
    {
        $component = new \Dotclear\Helper\Html\Form\None();

        $this->assertSame(
            \Dotclear\Helper\Html\Form\None::class,
            $component->getType()
        );
        $this->assertSame(
            \Dotclear\Helper\Html\Form\None::class,
            $component->getType()
        );
    }
}
