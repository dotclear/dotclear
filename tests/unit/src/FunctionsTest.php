<?php

declare(strict_types=1);

use Dotclear\Helper\L10n;
use PHPUnit\Framework\TestCase;

class FunctionsTest extends TestCase
{
    public function testTranslationFunctionForEmptyAndUntranslatedStrings(): void
    {
        L10n::init();

        $this->assertSame('', __(''));
        $this->assertSame('Unit test string', __('Unit test string'));
    }

    public function testTranslationFunctionPassesPluralArguments(): void
    {
        L10n::init('en');

        $this->assertSame('item', __('item', 'items', 1));
        $this->assertSame('items', __('item', 'items', 2));
    }
}
