<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Database\Mysqli;

use Dotclear\Database\StaticRecord;
use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Schema\Database\Mysqli\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    public function testDatabaseTypeConversions(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $schema = new Schema($connection);
        $length = 11;
        $default = null;

        $this->assertSame('integer', $schema->dbt2udt('int', $length, $default));
        $this->assertSame(0, $length);
        $length = 6;
        $this->assertSame('smallint', $schema->dbt2udt('tinyint', $length, $default));
        $this->assertSame(0, $length);
        $length = 20;
        $this->assertSame('bigint', $schema->dbt2udt('bigint', $length, $default));
        $this->assertSame(0, $length);
        $length = 8;
        $default = "'1970-01-01 00:00:00'";
        $this->assertSame('timestamp', $schema->dbt2udt('datetime', $length, $default));
        $this->assertSame('now()', $default);
        $length = 12;
        $this->assertSame('real', $schema->dbt2udt('float', $length, $default));
        $this->assertSame('float', $schema->dbt2udt('double', $length, $default));
        $this->assertSame('numeric', $schema->dbt2udt('decimal', $length, $default));
        $this->assertSame(0, $length);
        $this->assertSame('text', $schema->dbt2udt('longtext', $length, $default));

        $length = 30;
        $default = 'now()';
        $this->assertSame('datetime', $schema->udt2dbt('timestamp', $length, $default));
        $this->assertSame("'1970-01-01 00:00:00'", $default);
        $this->assertSame('float', $schema->udt2dbt('real', $length, $default));
        $this->assertSame('double', $schema->udt2dbt('float', $length, $default));
        $this->assertSame('longtext', $schema->udt2dbt('text', $length, $default));
        $this->assertSame(0, $length);
        $this->assertSame('custom', $schema->udt2dbt('custom', $length, $default));
    }

    public function testCreateTableUsesMysqlEscapingAndEncoding(): void
    {
        $connection = $this->createMock(ConnectionInterface::class);
        $connection->method('escapeSystem')->willReturnCallback(static fn (string $name): string => '`' . $name . '`');
        $connection->method('formatValue')->willReturnCallback(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '');
        $connection->expects($this->once())
            ->method('execute')
            ->with($this->stringContains('ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_bin'));

        (new Schema($connection))->db_create_table('items', [
            'item_id' => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
            'name'    => ['type' => 'varchar', 'len' => 20, 'default' => "'x'", 'null' => true],
        ]);
    }

    public function testReadsMysqlSchemaMetadata(): void
    {
        $results = [
            StaticRecord::newFromArray([['items'], ['']]),
            StaticRecord::newFromArray([
                ['Field' => ' name ', 'Type' => 'varchar(20)', 'Null' => 'YES', 'Default' => 'NULL'],
                ['Field' => 'created', 'Type' => 'timestamp', 'Null' => 'NO', 'Default' => 'CURRENT_TIMESTAMP'],
                ['Field' => 'empty_default', 'Type' => 'varchar(20)', 'Null' => 'NO', 'Default' => ''],
            ]),
            StaticRecord::newFromArray([
                ['Key_name' => 'PRIMARY', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'id'],
                ['Key_name' => 'uk_items', 'Non_unique' => 0, 'Seq_in_index' => 2, 'Column_name' => 'name'],
                ['Key_name' => 'uk_items', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'tenant_id'],
                ['Key_name' => 'idx_items', 'Non_unique' => 1, 'Seq_in_index' => 1, 'Column_name' => 'created'],
            ]),
            StaticRecord::newFromArray([
                ['Key_name' => 'PRIMARY', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'id', 'Index_type' => 'BTREE'],
                ['Key_name' => 'uk_items', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'name', 'Index_type' => 'BTREE'],
                ['Key_name' => 'idx_items', 'Non_unique' => 1, 'Seq_in_index' => 2, 'Column_name' => 'created', 'Index_type' => 'BTREE'],
                ['Key_name' => 'idx_items', 'Non_unique' => 1, 'Seq_in_index' => 1, 'Column_name' => 'name', 'Index_type' => 'BTREE'],
            ]),
            StaticRecord::newFromArray([[
                'items',
                "CREATE TABLE items (\n  CONSTRAINT `fk_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE ON UPDATE SET NULL\n)",
            ]]),
        ];
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('escapeSystem')->willReturnCallback(static fn (string $name): string => '`' . $name . '`');
        $connection->method('select')->willReturnCallback(static function (string $sql) use (&$results): StaticRecord {
            return array_shift($results) ?? throw new \LogicException('No schema fixture result is queued.');
        });

        $schema = new Schema($connection);

        $this->assertSame(['items'], $schema->getTables());
        $this->assertSame([
            'name'    => ['type' => 'varchar', 'len' => 20, 'null' => true, 'default' => null],
            'created' => ['type' => 'timestamp', 'len' => 0, 'null' => false, 'default' => "'CURRENT_TIMESTAMP'"],
            'empty_default' => ['type' => 'varchar', 'len' => 20, 'null' => false, 'default' => "''"],
        ], $schema->getColumns('items'));
        $this->assertSame([
            ['name' => 'PRIMARY', 'primary' => true, 'unique' => true, 'cols' => ['id']],
            ['name' => 'uk_items', 'primary' => false, 'unique' => true, 'cols' => ['tenant_id', 'name']],
        ], $schema->getKeys('items'));
        $this->assertSame([
            ['name' => 'idx_items', 'type' => 'BTREE', 'cols' => [1 => 'name', 2 => 'created']],
        ], $schema->getIndexes('items'));
        $this->assertSame([
            ['name' => 'fk_parent', 'c_cols' => ['parent_id'], 'p_table' => 'parents', 'p_cols' => ['id'], 'update' => 'set null', 'delete' => 'cascade'],
        ], $schema->getReferences('items'));
    }

    public function testMysqlDdlOperations(): void
    {
        $queries = [];
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('escapeSystem')->willReturnCallback(static fn (string $name): string => '`' . $name . '`');
        $connection->method('formatValue')->willReturnCallback(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '');
        $connection->method('execute')->willReturnCallback(static function (string $sql) use (&$queries): bool {
            $queries[] = $sql;

            return true;
        });
        $schema = new Schema($connection);

        $schema->createField('items', 'note', 'text', 20, true, null);
        $schema->createPrimary('items', 'pk_items', ['id']);
        $schema->createUnique('items', 'uk_items', ['name']);
        $schema->createIndex('items', 'idx_items', 'BTREE', ['name']);
        $schema->createReference('fk_parent', 'items', ['parent_id'], 'parents', ['id'], 'cascade', false);
        $schema->alterField('items', 'name', 'timestamp', 0, false, 'now()');
        $schema->alterPrimary('items', 'PRIMARY', 'PRIMARY', ['id']);
        $schema->alterUnique('items', 'uk_items', 'uk_new', ['name']);
        $schema->alterIndex('items', 'idx_items', 'idx_new', 'BTREE', ['name']);
        $schema->alterReference('fk_parent', 'fk_new', 'items', ['parent_id'], 'parents', ['id'], false, 'cascade');
        $schema->dropUnique('items', 'uk_new');

        $this->assertCount(12, $queries);
        $this->assertStringContainsString('ADD COLUMN `note` longtext', $queries[0]);
        $this->assertStringContainsString('ADD CONSTRAINT PRIMARY KEY (`id`)', $queries[1]);
        $this->assertStringContainsString('ON UPDATE cascade', $queries[4]);
        $this->assertStringContainsString('CHANGE COLUMN `name` `name` datetime', $queries[5]);
        $this->assertStringContainsString('DROP FOREIGN KEY `fk_parent`', $queries[9]);
        $this->assertStringContainsString('ON DELETE cascade', $queries[10]);
    }
}
