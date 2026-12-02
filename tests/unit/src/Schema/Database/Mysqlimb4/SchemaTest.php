<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Database\Mysqlimb4;

use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Schema\Database\Mysqlimb4\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    public function testCreateTableUsesUtf8mb4Collation(): void
    {
        $query = '';
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('escapeSystem')->willReturnCallback(static fn (string $name): string => '`' . $name . '`');
        $connection->method('formatValue')->willReturn('');
        $connection->method('execute')->willReturnCallback(static function (string $sql) use (&$query): bool {
            $query = $sql;

            return true;
        });

        (new Schema($connection))->createTable('items', [
            'item_id' => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
        ]);

        $this->assertStringContainsString('ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $query);
    }
}
