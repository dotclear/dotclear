<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Html\Form;

use PHPUnit\Framework\TestCase;

class StrongTest extends TestCase
{
    public function test(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Strong('TEXT');
        $rendered  = $component->render();

        $this->assertSame(
            '<strong>TEXT</strong>',
            $rendered
        );
    }

    public function testGetElement(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Strong();

        $this->assertSame(
            'strong',
            $component->getElement()
        );
    }

    public function testWithItems(): void
    {
        $component = new \Dotclear\Helper\Html\Form\Strong();
        $component
            ->separator(' - ')
            ->items([
                (new \Dotclear\Helper\Html\Form\Link())->href('#')->text('FIRST'),
                (new \Dotclear\Helper\Html\Form\Link())->href('#')->text('SECOND'),
            ]);
        $rendered = $component->render();

        $this->assertSame(
            '<strong><a href="#">FIRST</a> - <a href="#">SECOND</a></strong>',
            $rendered
        );
    }
}
