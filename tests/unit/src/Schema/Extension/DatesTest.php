<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Extension;

use Dotclear\Database\MetaRecord;
use Dotclear\Schema\Extension\Dates;
use PHPUnit\Framework\TestCase;

class DatesTest extends TestCase
{
    public function testDatePartsAndArchiveUrl(): void
    {
        $record = MetaRecord::newFromArray([['dt' => '2024-02-29 12:34:56']]);

        $this->assertSame(1709210096, Dates::ts($record));
        $this->assertSame('2024', Dates::year($record));
        $this->assertSame('02', Dates::month($record));
        $this->assertSame('29', Dates::day($record));
    }

    public function testYearBoundariesRestoreRecordPosition(): void
    {
        $record = MetaRecord::newFromArray([
            ['dt' => '2023-12-31'],
            ['dt' => '2024-01-01'],
            ['dt' => '2024-12-31'],
            ['dt' => '2025-01-01'],
        ]);
        $record->extend(Dates::class);
        $record->index(1);

        $this->assertTrue(Dates::yearHeader($record));
        $this->assertSame(1, $record->index());

        $record->index(2);
        $this->assertTrue(Dates::yearFooter($record));
        $this->assertSame(2, $record->index());

        $record->moveEnd();
        $this->assertTrue(Dates::yearFooter($record));
        $this->assertSame(3, $record->index());
    }
}
