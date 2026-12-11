<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\OAuth2\Client;

use PHPUnit\Framework\TestCase;

class StateTest extends TestCase
{
    public function testEmpty(): void
    {
        $state = new \Dotclear\Helper\OAuth2\Client\State();

        $this->assertFalse(
            $state->check(null)
        );

        $this->assertFalse(
            $state->check('ABCD')
        );

        $this->assertFalse(
            $state->check('')
        );

        // A generated state is 16 random bytes, hex encoded
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $state->state);

        $this->assertTrue(
            $state->check($state->state)
        );
    }

    public function testFull(): void
    {
        $state = new \Dotclear\Helper\OAuth2\Client\State('ABCD');

        $this->assertFalse(
            $state->check(null)
        );

        $this->assertFalse(
            $state->check('abcd')
        );

        $this->assertFalse(
            $state->check('')
        );

        $this->assertFalse(
            $state->check('ABCDE')
        );

        $this->assertTrue(
            $state->check('ABCD')
        );
    }
}
