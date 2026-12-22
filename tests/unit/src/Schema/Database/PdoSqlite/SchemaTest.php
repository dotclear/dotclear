<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Database\PdoSqlite;

use Dotclear\Exception\DatabaseException;
use Dotclear\Interface\Database\SchemaInterface;
use Dotclear\Schema\Database\PdoSqlite\Handler;
use Dotclear\Schema\Database\PdoSqlite\Schema;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class SchemaTestSqliteHandler extends Handler
{
    public function schema(): SchemaInterface
    {
        return new Schema($this);
    }

    protected function db_post_connect(PDO $handle): void
    {
    }
}

#[RequiresPhpExtension('pdo_sqlite')]
class SchemaTest extends TestCase
{
    public function testSchemaOperationsAgainstSqliteMemoryDatabase(): void
    {
        $connection = new SchemaTestSqliteHandler('', ':memory:');
        $schema     = $connection->schema();

        $schema->createTable('parents', [
            'id' => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
        ]);
        $schema->createPrimary('parents', 'pk_parents', ['id']);
        $schema->createTable('children', [
            'id'        => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
            'parent_id' => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => true],
        ]);
        $schema->createPrimary('children', 'pk_children', ['id']);
        $schema->createUnique('children', 'uk_children_parent', ['parent_id']);
        $schema->createReference('fk_children_parent', 'children', ['parent_id'], 'parents', ['id'], 'cascade', 'set null');
        $schema->createIndex('children', 'idx_children_parent', 'btree', ['parent_id']);
        $schema->flushStack();

        $connection->execute('INSERT INTO parents (id) VALUES (1)');
        $connection->execute('INSERT INTO children (id, parent_id) VALUES (1, 1)');
        $connection->execute('UPDATE parents SET id = 2 WHERE id = 1');
        $this->assertSame(2, $connection->select('SELECT parent_id FROM children')->field('parent_id'));

        $this->assertContains('parents', $schema->getTables());
        $this->assertSame('INTEGER', $schema->getColumns('children')['parent_id']['type']);
        $this->assertSame('pk_children', $schema->getKeys('children')[0]['name']);
        $this->assertSame('uk_children_parent', $schema->getKeys('children')[1]['name']);
        $this->assertSame(['parent_id'], $schema->getIndexes('children')[0]['cols']);
        $this->assertSame('fk_children_parent', $schema->getReferences('children')[0]['name']);

        $connection->execute('DELETE FROM parents WHERE id = 2');
        $this->assertNull($connection->select('SELECT parent_id FROM children')->field('parent_id'));

        $connection->vacuum('parents');
        $connection->close();
    }

    public function testUnsupportedSqliteSchemaChangesThrow(): void
    {
        $connection = new SchemaTestSqliteHandler('', ':memory:');
        $schema     = $connection->schema();

        $this->expectException(DatabaseException::class);
        $schema->alterPrimary('items', 'pk_items', 'pk_items_new', ['id']);
    }

    public function testUnsupportedSqliteAlterationsAndCompositeReferencesThrow(): void
    {
        $connection = new SchemaTestSqliteHandler('', ':memory:');
        $schema     = $connection->schema();

        $this->expectException(DatabaseException::class);
        $schema->alterField('items', 'name', 'varchar', 30, true, null);
    }

    public function testSqliteRejectsCompositeForeignKeys(): void
    {
        $connection = new SchemaTestSqliteHandler('', ':memory:');
        $schema     = $connection->schema();
        $schema->createTable('children', [
            'parent_id'  => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
            'parent_key' => ['type' => 'integer', 'len' => 0, 'default' => null, 'null' => false],
        ]);

        $this->expectException(DatabaseException::class);
        $schema->createReference('fk_composite', 'children', ['parent_id', 'parent_key'], 'parents', ['id'], false, false);
    }

    public function testSqliteTypeConversions(): void
    {
        $connection = new SchemaTestSqliteHandler('', ':memory:');
        $schema     = $connection->schema();
        $length     = 9;
        $default    = null;

        $this->assertSame('integer', $schema->dbt2udt('bigint', $length, $default));
        $this->assertSame('text', $schema->dbt2udt('longtext', $length, $default));
        $this->assertSame('timestamp', $schema->udt2dbt('date', $length, $default));
        $this->assertSame('integer', $schema->udt2dbt('smallint', $length, $default));
        $this->assertSame('float', $schema->udt2dbt('float', $length, $default));
        $default = 'now()';
        $this->assertSame('timestamp', $schema->udt2dbt('timestamp', $length, $default));
        $this->assertSame("'1970-01-01 00:00:00'", $default);

        $connection->close();
    }
}
