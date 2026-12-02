<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema;

use Dotclear\Database\Structure;
use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Schema\Schema;
use PHPUnit\Framework\TestCase;

class SchemaTest extends TestCase
{
    public function testFillStructureForDefaultDriver(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('driver')->willReturn('mysqli');

        $structure = new Structure($connection);
        Schema::fillStructure($structure);

        $tables = $structure->getTables();
        $this->assertCount(17, $tables);
        $this->assertArrayHasKey('blog', $tables);
        $this->assertArrayHasKey('post', $tables);
        $this->assertArrayHasKey('comment', $tables);

        $blog = $tables['blog'];
        $this->assertArrayHasKey('blog_id', $blog->getFields());
        $this->assertSame(['blog_id'], $blog->getKeys()['pk_blog']['cols']);
        $this->assertSame(['blog_id', 'post_dt', 'post_id'], $tables['post']->getIndexes()['idx_blog_post_post_dt_post_id']['cols']);
        $this->assertArrayHasKey('fk_comment_post', $tables['comment']->getReferences());
    }

    public function testFillStructureAddsPostgresqlNullIndexes(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('driver')->willReturn('pgsql');

        $structure = new Structure($connection);
        Schema::fillStructure($structure);

        $this->assertSame(
            ['type' => 'btree', 'cols' => ['(blog_id IS NULL)']],
            $structure->getTables()['setting']->getIndexes()['idx_setting_blog_id_null']
        );
        $this->assertSame(
            ['type' => 'btree', 'cols' => ['(user_id IS NULL)']],
            $structure->getTables()['pref']->getIndexes()['idx_pref_user_id_null']
        );
    }
}
