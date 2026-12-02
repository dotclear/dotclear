<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Database\Pgsql;

use Dotclear\Database\StaticRecord;
use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Schema\Database\Pgsql\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    public function testReadsPostgresqlSchemaMetadata(): void
    {
        $results = [
            StaticRecord::newFromArray([['items'], ['']]),
            StaticRecord::newFromArray([
                ['column_name' => 'id', 'udt_name' => 'int4', 'character_maximum_length' => null, 'is_nullable' => 'NO', 'column_default' => '(-2)::integer'],
                ['column_name' => 'optional', 'udt_name' => 'text', 'character_maximum_length' => null, 'is_nullable' => 'YES', 'column_default' => 'NULL'],
            ]),
            StaticRecord::newFromArray([['idxname' => 'pk_items', 'indisprimary' => 1, 'indisunique' => 1, 'indnatts' => 2, 'oid' => 10]]),
            StaticRecord::newFromArray([['id']]),
            StaticRecord::newFromArray([['kind']]),
            StaticRecord::newFromArray([['idxname' => 'idx_items_kind', 'amname' => 'btree', 'indnatts' => 1, 'oid' => 20]]),
            StaticRecord::newFromArray([['kind']]),
            StaticRecord::newFromArray([[
                'conname'      => 'fk_items_parent',
                'conkey'       => '{2}',
                'confkey'      => '{1}',
                'confupdtype'  => 'c',
                'confdeltype'  => 'n',
                'conrelid'     => 30,
                'confrelid'    => 40,
                'reftab'       => 'parents',
            ]]),
            StaticRecord::newFromArray([['conattname' => 'parent_id', 'confattname' => 'id']]),
        ];

        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('escapeStr')->willReturnArgument(0);
        $connection->method('select')->willReturnCallback(static function (string $sql) use (&$results): StaticRecord {
            return array_shift($results) ?? throw new \LogicException('No schema fixture result is queued.');
        });

        $schema = new Schema($connection);

        $this->assertSame(['items'], $schema->getTables());
        $this->assertSame([
            'id'       => ['type' => 'int4', 'len' => 0, 'null' => false, 'default' => '-2'],
            'optional' => ['type' => 'text', 'len' => 0, 'null' => true, 'default' => null],
        ], $schema->getColumns('items'));
        $this->assertSame([
            ['name' => 'pk_items', 'primary' => true, 'unique' => true, 'cols' => ['id', 'kind']],
        ], $schema->getKeys('items'));
        $this->assertSame([
            ['name' => 'idx_items_kind', 'type' => 'btree', 'cols' => ['kind']],
        ], $schema->getIndexes('items'));
        $this->assertSame([
            ['name' => 'fk_items_parent', 'c_cols' => ['parent_id'], 'p_table' => 'parents', 'p_cols' => ['id'], 'update' => 'cascade', 'delete' => 'set null'],
        ], $schema->getReferences('items'));
    }

    public function testPostgresqlDdlGeneration(): void
    {
        $queries = [];
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('escapeSystem')->willReturnCallback(static fn (string $name): string => '"' . $name . '"');
        $connection->method('formatValue')->willReturnCallback(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '');
        $connection->method('execute')->willReturnCallback(static function (string $sql) use (&$queries): bool {
            $queries[] = $sql;

            return true;
        });

        $schema = new Schema($connection);
        $schema->createTable('items', [
            'id'   => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
            'name' => ['type' => 'varchar', 'len' => 20, 'default' => "'x'", 'null' => true],
        ]);
        $schema->createField('items', 'note', 'text', null, true, null);
        $schema->createPrimary('items', 'pk_items', ['id']);
        $schema->createUnique('items', 'uk_items_name', ['name']);
        $schema->createIndex('items', 'idx_items_name', 'btree', ['name']);
        $schema->createReference('fk_items_parent', 'items', ['parent_id'], 'parents', ['id'], false, 'cascade');
        $schema->alterField('items', 'name', 'text', null, false, "'default'");
        $schema->alterPrimary('items', 'pk_items', 'pk_items_new', ['id']);
        $schema->alterUnique('items', 'uk_items_name', 'uk_items_name_new', ['name']);
        $schema->alterIndex('items', 'idx_items_name', 'idx_items_name_new', 'hash', ['name']);
        $schema->alterReference('fk_items_parent', 'fk_items_parent_new', 'items', ['parent_id'], 'parents', ['id'], 'cascade', false);
        $schema->dropUnique('items', 'uk_items_name');

        $this->assertCount(18, $queries);
        $this->assertStringContainsString('CREATE TABLE "items"', $queries[0]);
        $this->assertSame('CREATE INDEX idx_items_name ON items USING btree(name)', $queries[4]);
        $this->assertSame('ALTER TABLE items ALTER COLUMN name SET DEFAULT \'default\'', $queries[7]);
        $this->assertSame('ALTER TABLE items DROP CONSTRAINT fk_items_parent', $queries[15]);
    }
}
