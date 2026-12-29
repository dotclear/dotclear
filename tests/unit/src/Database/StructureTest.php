<?php

declare(strict_types=1);

namespace Dotclear\Tests\Database;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Dotclear\Database\AbstractHandler;
use Dotclear\Interface\Database\SchemaInterface;

#[AllowMockObjectsWithoutExpectations]
class StructureTest extends TestCase
{
    private \Dotclear\Database\Structure $structure;

    /**
     * @var array<string, array{
     *     columns: array<string, array{type: string, len: int, null: bool, default: mixed}>,
     *     keys: list<array{name: string, primary: bool, unique: bool, cols: list<string>}>,
     *     indexes: list<array{name: string, type: string, cols: list<string>}>,
     *     references: list<array{name: string, c_cols: list<string>, p_table: string, p_cols: list<string>, update: string, delete: string}>
     * }>
     */
    private array $info;

    private function getConnection(string $driver, string $driver_folder, string $syntax): AbstractHandler&MockObject
    {
        $handlerClass = match ($driver_folder) {
            'Mysqli'      => \Dotclear\Schema\Database\Mysqli\Handler::class,
            'Mysqlimb4'   => \Dotclear\Schema\Database\Mysqlimb4\Handler::class,
            'Pgsql'       => \Dotclear\Schema\Database\Pgsql\Handler::class,
            'PdoSqlite'   => \Dotclear\Schema\Database\PdoSqlite\Handler::class,
            'PdoMysql'    => \Dotclear\Schema\Database\PdoMysql\Handler::class,
            'PdoMysqlMb4' => \Dotclear\Schema\Database\PdoMysqlMb4\Handler::class,
            'PdoPgsql'    => \Dotclear\Schema\Database\PdoPgsql\Handler::class,
            default       => throw new \LogicException('Unknown database handler: ' . $driver_folder),
        };
        $mock = $this->getMockBuilder($handlerClass)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'link',
                'driver',
                'syntax',
                'escapeStr',
                'execute',
                'select',
                'schema',
            ])
            ->getMock();

        // Common return values
        $info = [
            'con'  => $mock,
            'cols' => 0,
            'rows' => 0,
            'info' => [
                'name' => [],
                'type' => [],
            ],
        ];

        $mock->method('link')->willReturn($mock);
        $mock->method('driver')->willReturn($driver);
        $mock->method('syntax')->willReturn($syntax);
        $mock->method('escapeStr')->willReturnCallback(fn (string $str): string => addslashes($str));
        $mock->method('execute')->willReturn(true);
        $mock->method('select')->willReturn(
            !str_starts_with($driver, 'pdo') ?
                new \Dotclear\Database\Record(null, $info) :
                new \Dotclear\Database\StaticRecord(null, $info)
        );

        return $mock;
    }

    private function getSchema(AbstractHandler&MockObject $con, string $schema_folder): SchemaInterface&MockObject
    {
        $schemaClass = match ($schema_folder) {
            'Mysql'     => \Dotclear\Schema\Database\Mysqli\Schema::class,
            'Mysqli'    => \Dotclear\Schema\Database\Mysqli\Schema::class,
            'Mysqlimb4' => \Dotclear\Schema\Database\Mysqlimb4\Schema::class,
            'Pgsql'     => \Dotclear\Schema\Database\Pgsql\Schema::class,
            'PdoSqlite' => \Dotclear\Schema\Database\PdoSqlite\Schema::class,
            default     => throw new \LogicException('Unknown database schema: ' . $schema_folder),
        };
        $mock = $this->getMockBuilder($schemaClass)
            ->setConstructorArgs([$con])
            ->onlyMethods([
                'flushStack',
                'getTables',
                'getColumns',
                'getKeys',
                'getIndexes',
                'getReferences',
            ])
            ->getMock();

        // Update $con->schema()
        $con->method('schema')->willReturn($mock);

        // Common return values
        $table_exists = static fn (mixed $table): bool => is_string($table) && in_array($table, ['dc_table', 'dc_dc_table'], true);

        $mock->method('getTables')->willReturnCallback(function (): array {
            $res    = [];
            $tables = $this->structure->getTables();
            if ($tables !== []) {
                $res = array_keys($tables);
            }

            return $res;
        });
        $mock->method('getColumns')->willReturnCallback(fn ($table) => $table_exists($table) ? $this->info['dc_table']['columns'] : []);
        $mock->method('getKeys')->willReturnCallback(fn ($table) => $table_exists($table) ? $this->info['dc_table']['keys'] : []);
        $mock->method('getIndexes')->willReturnCallback(fn ($table) => $table_exists($table) ? $this->info['dc_table']['indexes'] : []);
        $mock->method('getReferences')->willReturnCallback(fn ($table) => $table_exists($table) ? $this->info['dc_table']['references'] : []);

        return $mock;
    }

    #[DataProvider('dataProviderTest')]
    public function test(string $driver, string $driver_folder, string $syntax, string $schema): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);

        $structure = new \Dotclear\Database\Structure($con, 'dc_');

        $this->assertSame(
            $driver,
            $structure->driver()
        );
        ;

        // Add a table

        $structure->table('table');
        $tables = $structure->getTables();

        $this->assertEquals(
            1,
            count($tables)
        );
        $this->assertEquals(
            ['dc_table'],
            array_keys($tables)
        );

        $this->assertTrue(
            $structure->tableExists('table')
        );
        ;

        // Create a second table

        $this->assertEquals(
            [],
            $structure->table('table_bis')->getFields()
        );
        $this->assertEquals(
            [],
            $structure->table('table')->getFields()
        );

        $tables = $structure->getTables();

        $this->assertEquals(
            2,
            count($tables)
        );
        $this->assertEquals(
            ['dc_table', 'dc_table_bis'],
            array_keys($tables)
        );
    }

    /**
     * @return list<array>
     */
    public static function dataProviderTest(): array
    {
        return [
            // driver, driver_folder, syntax, schema_folder
            ['mysqli', 'Mysqli', 'mysql', 'Mysql'],
            ['mysqlimb4', 'Mysqlimb4', 'mysql', 'Mysqlimb4'],
            ['pgsql', 'Pgsql', 'postgresql', 'Pgsql'],
            ['pdosqlite', 'PdoSqlite', 'sqlite', 'PdoSqlite'],
        ];
    }

    /**
     * @param array{table: string, fields: list<array{string, string, int, bool, mixed}>, primary: list<string>, unique: list<list<string>>, indexes: list<list<string>>, references: list<list<string>>} $data
     * @param array<string, array{columns: array<string, array{type: string, len: int, null: bool, default: mixed}>, keys: list<array{name: string, primary: bool, unique: bool, cols: list<string>}>, indexes: list<array{name: string, type: string, cols: list<string>}>, references: list<array{name: string, c_cols: list<string>, p_table: string, p_cols: list<string>, update: string, delete: string}>}> $info
     * @param list<string>              $sql
     * @param list<string>              $sql_bis
     */
    #[DataProvider('dataProviderTestSynchronize')]
    public function testSynchronize(string $driver, string $driver_folder, string $syntax, string $schema_folder, array $data, array $info, array $sql, array $sql_bis): void
    {
        if ($syntax === 'sqlite') {
            // @phpstan-ignore method.deprecated (how to replace with #[DoesNotPerformAssertions] attribute?)
            $this->expectNotToPerformAssertions();
        } else {
            $con = $this->getConnection($driver, $driver_folder, $syntax);
            $this->getSchema($con, $schema_folder);

            // Prepare current structure
            $current_str = new \Dotclear\Database\Structure($con, 'dc_');

            // Prepare new structure (empty)
            $update_str = new \Dotclear\Database\Structure($con, 'dc_');

            $this->structure = $current_str;
            $this->info      = $info;

            $this->assertSame(
                0,
                $current_str->synchronize($update_str)
            );

            // Add some stuff to update structure, then run synchronize and test execute queries
            $table = $update_str->table($data['table']);
            foreach ($data['fields'] as $field) {
                $table->field(...$field);
            }
            $table->primary(...$data['primary']);
            foreach ($data['unique'] as $unique) {
                $table->unique(...$unique);
            }
            foreach ($data['indexes'] as $index) {
                $table->index(...$index);
            }
            foreach ($data['references'] as $reference) {
                $table->reference(...$reference);
            }

            // Expect SQL calls on synchronize
            $matcher   = $this->exactly(count($sql));
            $callIndex = 0;
            $con->expects($matcher)->method('execute')->with(
                $this->callback(function (mixed $query) use ($sql, &$callIndex): bool {
                    $expected = $sql[$callIndex] ?? null;
                    ++$callIndex;

                    return $query === $expected;
                })
            );

            $synchro = $current_str->synchronize($update_str);

            // @phpstan-ignore method.impossibleType
            $this->assertSame(
                4,
                $synchro
            );
        }
    }

    /**
     * @param array{table: string, fields: list<array{string, string, int, bool, mixed}>, primary: list<string>, unique: list<list<string>>, indexes: list<list<string>>, references: list<list<string>>} $data
     * @param array<string, array{columns: array<string, array{type: string, len: int, null: bool, default: mixed}>, keys: list<array{name: string, primary: bool, unique: bool, cols: list<string>}>, indexes: list<array{name: string, type: string, cols: list<string>}>, references: list<array{name: string, c_cols: list<string>, p_table: string, p_cols: list<string>, update: string, delete: string}>}> $info
     * @param list<string>              $sql
     * @param list<string>              $sql_bis
     */
    #[DataProvider('dataProviderTestSynchronize')]
    public function testSynchronizeWithModifications(string $driver, string $driver_folder, string $syntax, string $schema_folder, array $data, array $info, array $sql, array $sql_bis): void
    {
        if ($syntax === 'sqlite') {
            // @phpstan-ignore method.deprecated (how to replace with #[DoesNotPerformAssertions] attribute?)
            $this->expectNotToPerformAssertions();
        } else {
            $con    = $this->getConnection($driver, $driver_folder, $syntax);
            $schema = $this->getSchema($con, $schema_folder);

            // Prepare current structure
            $current_str = new \Dotclear\Database\Structure($con, 'dc_');

            // Prepare new structure (empty)
            $update_str = new \Dotclear\Database\Structure($con, 'dc_');

            $this->structure = $current_str;
            $this->info      = $info;

            $this->assertSame(
                0,
                $current_str->synchronize($update_str)
            );

            // Add some stuff to update structure, then run synchronize and test execute queries
            $table = $update_str->table($data['table']);
            foreach ($data['fields'] as $field) {
                $table->field(...$field);
            }
            $table->primary(...$data['primary']);
            foreach ($data['unique'] as $unique) {
                $table->unique(...$unique);
            }
            foreach ($data['indexes'] as $index) {
                $table->index(...$index);
            }
            foreach ($data['references'] as $reference) {
                $table->reference(...$reference);
            }

            $synchro = $current_str->synchronize($update_str);

            // @phpstan-ignore method.impossibleType
            $this->assertSame(
                4,
                $synchro
            );

            // Test structure modifications (not for SQlite)

            $this->structure = $update_str;

            // Add some stuff to current structure, then run synchronize and test execute queries

            // Prepare new structure
            $update_bis_str = new \Dotclear\Database\Structure($con, 'dc_');

            // Clone existing structure
            $table = $update_bis_str->table($data['table']);
            foreach ($data['fields'] as $field) {
                $table->field(...$field);
            }
            $table->primary(...$data['primary']);
            foreach ($data['unique'] as $unique) {
                $table->unique(...$unique);
            }
            foreach ($data['indexes'] as $index) {
                $table->index(...$index);
            }
            foreach ($data['references'] as $reference) {
                $table->reference(...$reference);
            }

            // Fields
            // Add a new field
            $table->field('extra', 'TEXT', 0, true, null);
            // Modify an existing field
            $table->field('fullname', 'TEXT', 0, true, null);

            // Keys
            // Add a new key
            $table->unique('uk_name', 'name');
            // Modify ab existing key
            $table->unique('uk_uid', 'id', 'name');

            // Indexes
            // Add a new index
            $table->index('idx_cost', 'btree', 'cost', 'discount');
            // Modify an existing index
            $table->index('idx_name', 'btree', 'fullname');

            // References
            // Add a new reference
            $table->reference('fk_uid', 'uid', 'dc_uid', 'uid', 'cascade', 'cascade');
            // Modify an existing reference
            $table->reference('fk_contact', 'name', 'dc_contact', 'id', 'cascade', 'cascade');

            // Check current structure

            $this->assertNotCount(
                0,
                $update_str->getTables()
            );
            $this->assertTrue(
                $update_str->tableExists($data['table'])
            );
            $this->assertSame(
                array_keys($update_str->getTables()),
                $schema->getTables()
            );
            $this->assertSame(
                $info['dc_table']['columns'],
                $schema->getColumns($data['table'])
            );
            $this->assertSame(
                $info['dc_table']['keys'],
                $schema->getKeys($data['table'])
            );
            $this->assertSame(
                $info['dc_table']['indexes'],
                $schema->getIndexes($data['table'])
            );
            $this->assertSame(
                $info['dc_table']['references'],
                $schema->getReferences($data['table'])
            );

            // Check new structure

            $this->assertNotCount(
                0,
                $update_bis_str->getTables()
            );
            $this->assertTrue(
                $update_bis_str->tableExists($data['table'])
            );

            $matcher_bis  = $this->exactly(count($sql_bis));
            $callIndexBis = 0;
            $con->expects($matcher_bis)->method('execute')->with(
                $this->callback(function ($query) use ($sql_bis, &$callIndexBis): bool {
                    $expected = $sql_bis[$callIndexBis] ?? null;
                    ++$callIndexBis;

                    return $query === $expected;
                })
            );

            // Run synchronize again and test execute queries
            $synchro = $update_str->synchronize($update_bis_str);

            $this->assertSame(
                4,
                $synchro
            );
        }
    }

    /**
     * @return list<array>
     */
    public static function dataProviderTestSynchronize(): array
    {
        $data = [
            'table'  => 'dc_table',
            'fields' => [
                // Name, type, length, null=true, default=false
                ['id', 'INTEGER', 0, false, 0],
                ['status', 'SMALLINT', 0, true, -1],
                ['uid', 'BIGINT', 0, true, null],
                ['cost', 'FLOAT', 0, true, null],
                ['discount', 'REAL', 0, true, null],
                ['number', 'NUMERIC', 0, true, null],
                ['date', 'DATE', 0, true, null],
                ['hour', 'TIME', 0, true, null],
                ['ts', 'TIMESTAMP', 0, true, 'now()'],
                ['name', 'CHAR', 255, true, null],
                ['fullname', 'VARCHAR', 0, true, null],
                ['description', 'TEXT', 0, true, null],
            ],
            'primary' => [
                'pk_id',
                'id',
            ],
            'unique' => [
                ['uk_uid', 'id', 'uid'],
            ],
            'indexes' => [
                ['idx_name', 'btree', 'name', 'fullname'],
            ],
            'references' => [
                ['fk_contact', 'name', 'dc_contact', 'name', 'cascade', 'cascade'],
            ],
        ];

        $info = [
            'dc_table' => [
                'columns'    => [],
                'keys'       => [],
                'indexes'    => [],
                'references' => [],
            ],
        ];

        // getColumns()
        foreach ($data['fields'] as $field) {
            $info['dc_table']['columns'] = [
                $field[0] => [
                    'type'    => strtolower($field[1]),
                    'len'     => $field[2],
                    'null'    => $field[3],
                    'default' => $field[4],
                ],
            ];
        }

        // getKeys()
        $primary = $data['primary'];
        $fields  = array_slice($primary, 1);

        $info['dc_table']['keys'][] = [
            'name'    => $primary[0],
            'primary' => true,
            'unique'  => true,
            'cols'    => $fields,
        ];
        foreach ($data['unique'] as $unique) {
            $fields = array_slice($unique, 1);

            $info['dc_table']['keys'][] = [
                'name'    => $unique[0],
                'primary' => false,
                'unique'  => true,
                'cols'    => $fields,
            ];
        }

        // getIndexes()
        foreach ($data['indexes'] as $index) {
            $fields = array_slice($index, 2);

            $info['dc_table']['indexes'][] = [
                'name' => $index[0],
                'type' => $index[1],
                'cols' => $fields,
            ];
        }

        // getReferences()
        foreach ($data['references'] as $reference) {
            $info['dc_table']['references'][] = [
                'name'    => $reference[0],
                'c_cols'  => [$reference[1]],
                'p_table' => $reference[2],
                'p_cols'  => [$reference[3]],
                'update'  => $reference[4],
                'delete'  => $reference[5],
            ];
        }

        return [
            // driver, driver_folder, syntax_folder, queries
            [
                'mysqli',
                'Mysqli',
                'mysql',
                'Mysqli',
                $data,
                $info,
                [
                    // Init
                    'CREATE TABLE `dc_dc_table` (
`id` integer NOT NULL DEFAULT 0,
`status` smallint NULL DEFAULT -1,
`uid` bigint NULL DEFAULT NULL,
`cost` double NULL DEFAULT NULL,
`discount` float NULL DEFAULT NULL,
`number` numeric NULL DEFAULT NULL,
`date` date NULL DEFAULT NULL,
`hour` time NULL DEFAULT NULL,
`ts` datetime NULL DEFAULT \'1970-01-01 00:00:00\',
`name` char(255) NULL DEFAULT NULL,
`fullname` varchar NULL DEFAULT NULL,
`description` longtext NULL DEFAULT NULL
) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_bin',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT PRIMARY KEY (`id`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_uid` (`id`,`uid`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_name` USING btree (`name`,`fullname`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_contact FOREIGN KEY (`name`) REFERENCES `dc_dc_contact` (`name`) ON UPDATE cascade ON DELETE cascade',
                ],
                [
                    // Synchro
                    'CREATE TABLE `dc_dc_table` (
`id` integer NOT NULL DEFAULT 0,
`status` smallint NULL DEFAULT -1,
`uid` bigint NULL DEFAULT NULL,
`cost` double NULL DEFAULT NULL,
`discount` float NULL DEFAULT NULL,
`number` numeric NULL DEFAULT NULL,
`date` date NULL DEFAULT NULL,
`hour` time NULL DEFAULT NULL,
`ts` datetime NULL DEFAULT \'1970-01-01 00:00:00\',
`name` char(255) NULL DEFAULT NULL,
`fullname` longtext NULL DEFAULT NULL,
`description` longtext NULL DEFAULT NULL,
`extra` longtext NULL DEFAULT NULL
) ENGINE=InnoDB CHARACTER SET utf8 COLLATE utf8_bin',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT PRIMARY KEY (`id`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_uid` (`id`,`name`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_name` (`name`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_name` USING btree (`fullname`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_cost` USING btree (`cost`,`discount`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_contact FOREIGN KEY (`name`) REFERENCES `dc_dc_contact` (`id`) ON UPDATE cascade ON DELETE cascade',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_uid FOREIGN KEY (`uid`) REFERENCES `dc_dc_uid` (`uid`) ON UPDATE cascade ON DELETE cascade',
                ],
            ],
            [
                'mysqlimb4',
                'Mysqlimb4',
                'mysql',
                'Mysqlimb4',
                $data,
                $info,
                [
                    // Init
                    'CREATE TABLE `dc_dc_table` (
`id` integer NOT NULL DEFAULT 0,
`status` smallint NULL DEFAULT -1,
`uid` bigint NULL DEFAULT NULL,
`cost` double NULL DEFAULT NULL,
`discount` float NULL DEFAULT NULL,
`number` numeric NULL DEFAULT NULL,
`date` date NULL DEFAULT NULL,
`hour` time NULL DEFAULT NULL,
`ts` datetime NULL DEFAULT \'1970-01-01 00:00:00\',
`name` char(255) NULL DEFAULT NULL,
`fullname` varchar NULL DEFAULT NULL,
`description` longtext NULL DEFAULT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT PRIMARY KEY (`id`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_uid` (`id`,`uid`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_name` USING btree (`name`,`fullname`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_contact FOREIGN KEY (`name`) REFERENCES `dc_dc_contact` (`name`) ON UPDATE cascade ON DELETE cascade',
                ],
                [
                    // Synchro
                    'CREATE TABLE `dc_dc_table` (
`id` integer NOT NULL DEFAULT 0,
`status` smallint NULL DEFAULT -1,
`uid` bigint NULL DEFAULT NULL,
`cost` double NULL DEFAULT NULL,
`discount` float NULL DEFAULT NULL,
`number` numeric NULL DEFAULT NULL,
`date` date NULL DEFAULT NULL,
`hour` time NULL DEFAULT NULL,
`ts` datetime NULL DEFAULT \'1970-01-01 00:00:00\',
`name` char(255) NULL DEFAULT NULL,
`fullname` longtext NULL DEFAULT NULL,
`description` longtext NULL DEFAULT NULL,
`extra` longtext NULL DEFAULT NULL
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT PRIMARY KEY (`id`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_uid` (`id`,`name`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT UNIQUE KEY `dc_uk_name` (`name`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_name` USING btree (`fullname`)',
                    'ALTER TABLE `dc_dc_table` ADD INDEX `dc_idx_cost` USING btree (`cost`,`discount`)',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_contact FOREIGN KEY (`name`) REFERENCES `dc_dc_contact` (`id`) ON UPDATE cascade ON DELETE cascade',
                    'ALTER TABLE `dc_dc_table` ADD CONSTRAINT dc_fk_uid FOREIGN KEY (`uid`) REFERENCES `dc_dc_uid` (`uid`) ON UPDATE cascade ON DELETE cascade',
                ],
            ],

            [
                'pgsql',
                'Pgsql',
                'postgresql',
                'Pgsql',
                $data,
                $info,
                [
                    // Init
                    'CREATE TABLE "dc_dc_table" (
id integer NOT NULL DEFAULT 0,
status smallint NULL DEFAULT -1,
uid bigint NULL DEFAULT NULL,
cost float NULL DEFAULT NULL,
discount real NULL DEFAULT NULL,
number numeric NULL DEFAULT NULL,
date date NULL DEFAULT NULL,
hour time NULL DEFAULT NULL,
ts timestamp NULL DEFAULT now(),
name char(255) NULL DEFAULT NULL,
fullname varchar NULL DEFAULT NULL,
description text NULL DEFAULT NULL
)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_pk_id PRIMARY KEY (id)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_uk_uid UNIQUE (id,uid)',
                    'CREATE INDEX dc_idx_name ON dc_dc_table USING btree(name,fullname)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_fk_contact FOREIGN KEY (name) REFERENCES dc_dc_contact (name) ON UPDATE cascade ON DELETE cascade',
                ],
                [
                    // Synchro
                    'CREATE TABLE "dc_dc_table" (
id integer NOT NULL DEFAULT 0,
status smallint NULL DEFAULT -1,
uid bigint NULL DEFAULT NULL,
cost float NULL DEFAULT NULL,
discount real NULL DEFAULT NULL,
number numeric NULL DEFAULT NULL,
date date NULL DEFAULT NULL,
hour time NULL DEFAULT NULL,
ts timestamp NULL DEFAULT now(),
name char(255) NULL DEFAULT NULL,
fullname text NULL DEFAULT NULL,
description text NULL DEFAULT NULL,
extra text NULL DEFAULT NULL
)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_pk_id PRIMARY KEY (id)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_uk_uid UNIQUE (id,name)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_uk_name UNIQUE (name)',
                    'CREATE INDEX dc_idx_name ON dc_dc_table USING btree(fullname)',
                    'CREATE INDEX dc_idx_cost ON dc_dc_table USING btree(cost,discount)',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_fk_contact FOREIGN KEY (name) REFERENCES dc_dc_contact (id) ON UPDATE cascade ON DELETE cascade',
                    'ALTER TABLE dc_dc_table ADD CONSTRAINT dc_fk_uid FOREIGN KEY (uid) REFERENCES dc_dc_uid (uid) ON UPDATE cascade ON DELETE cascade',
                ],
            ],

            [
                'pdosqlite',
                'PdoQqlite',
                'sqlite',
                'PdoSqlite',
                $data,
                $info,
                [
                    // Init
                    'CREATE TABLE dc_dc_table (id integer NOT NULL DEFAULT 0, status integer NULL DEFAULT -1, uid integer NULL DEFAULT NULL, cost float NULL DEFAULT NULL, discount real NULL DEFAULT NULL, number numeric NULL DEFAULT NULL, date timestamp NULL DEFAULT NULL, hour timestamp NULL DEFAULT NULL, ts timestamp NULL DEFAULT \'1970-01-01 00:00:00\', name char(255) NULL DEFAULT NULL, fullname varchar NULL DEFAULT NULL, description text NULL DEFAULT NULL, CONSTRAINT dc_pk_id PRIMARY KEY (id), CONSTRAINT dc_uk_uid UNIQUE (id,uid))',
                    'CREATE INDEX dc_idx_name ON dc_dc_table (name,fullname)',
                    "CREATE TRIGGER bir_dc_fk_contact BEFORE INSERT ON dc_dc_table FOR EACH ROW BEGIN SELECT RAISE(ROLLBACK,'insert on table \"dc_dc_table\" violates foreign key constraint \"dc_fk_contact\"') WHERE NEW.name IS NOT NULL AND (SELECT name FROM dc_dc_contact WHERE name = NEW.name) IS NULL; END;",
                    "CREATE TRIGGER bur_dc_fk_contact BEFORE UPDATE ON dc_dc_table FOR EACH ROW BEGIN SELECT RAISE(ROLLBACK,'update on table \"dc_dc_table\" violates foreign key constraint \"dc_fk_contact\"') WHERE NEW.name IS NOT NULL AND (SELECT name FROM dc_dc_contact WHERE name = NEW.name) IS NULL; END;",
                    'CREATE TRIGGER aur_dc_fk_contact AFTER UPDATE ON dc_dc_contact FOR EACH ROW BEGIN UPDATE dc_dc_table SET name = NEW.name WHERE name = OLD.name; END;',
                    'CREATE TRIGGER bdr_dc_fk_contact BEFORE DELETE ON dc_dc_contact FOR EACH ROW BEGIN DELETE FROM dc_dc_table WHERE name = OLD.name; END;',
                ],
                [
                    // Synchro
                    // No synchro with SQLite
                ],
            ],
        ];
    }
}
