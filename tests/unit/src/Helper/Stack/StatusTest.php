<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Stack;

use PHPUnit\Framework\TestCase;

class StatusTest extends TestCase
{
    public function test(): void
    {
        $status = new \Dotclear\Helper\Stack\Status(0, 'status_id', 'status', 'statuses', 'icon', 'icon_dark', false);

        $this->assertSame(
            0,
            $status->level()
        );
        $this->assertSame(
            'status_id',
            $status->id()
        );
        $this->assertSame(
            'status',
            $status->name()
        );
        $this->assertSame(
            'statuses',
            $status->pluralName()
        );
        $this->assertSame(
            'icon',
            $status->icon()
        );
        $this->assertSame(
            'icon_dark',
            $status->iconDark()
        );
        $this->assertFalse(
            $status->hidden()
        );
    }
}
