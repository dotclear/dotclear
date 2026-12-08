<?php

declare(strict_types=1);

namespace Dotclear\Tests\Database;

use Dotclear\Database\AbstractHandler;
use Dotclear\Interface\Database\ConnectionInterface;
use Exception;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class StaticRecordTest extends TestCase
{
    /**
     * @param class-string<AbstractHandler> $handlerClass
     * @param list<non-empty-string>        $methods
     */
    private function createHandlerMock(string $handlerClass, array $methods): AbstractHandler&ConnectionInterface&MockObject
    {
        return $this->getMockBuilder($handlerClass)
            ->disableOriginalConstructor()
            ->onlyMethods($methods)
            ->getMock();
    }

    private function getConnection(string $driver, string $driver_folder, string $syntax): AbstractHandler&ConnectionInterface&MockObject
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
        $mock = $this->createHandlerMock($handlerClass, [
            'link',
            'select',
            'openCursor',
            'changes',
            'vacuum',
            'escapeStr',
            'driver',
            'syntax',
            'db_result_seek',
            'db_fetch_assoc',
        ]);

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
        $mock->method('select')->willReturn(
            !str_starts_with($driver, 'pdo') ?
            new \Dotclear\Database\Record([], $info) :
            new \Dotclear\Database\StaticRecord([], $info)
        );
        $mock->method('openCursor')->willReturn(new \Dotclear\Database\Cursor($mock, 'dc_table'));
        $mock->method('changes')->willReturn(1);
        $mock->method('escapeStr')->willReturnCallback(fn (string $str) => addslashes($str));
        $mock->method('driver')->willReturn($driver);
        $mock->method('syntax')->willReturn($syntax);

        return $mock;
    }

    /**
     * @param  array<array-key, mixed>  &$rows
     * @param  array{con: AbstractHandler|null, cols: int, rows: int, info: array{name: list<string>, type: list<string>}}  &$info
     */
    private function createRecord(string $driver, string $driver_folder, string $syntax, ?array &$rows, array &$info, bool &$valid, int &$pointer, bool $from_array = false): \Dotclear\Database\StaticRecord
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);

        $info['con'] = $con;

        $con->method('db_result_seek')->willReturnCallback(function ($res, $row) use (&$valid, &$pointer) {
            $valid   = ($row >= 0 && $row < 2);
            $pointer = $valid ? $row : 0;

            return $valid;
        });

        $con->method('db_fetch_assoc')->willReturnCallback(function ($res) use (&$valid, &$pointer, $rows) {
            if (!is_int($pointer)) {
                throw new \LogicException('Database row pointer must be an integer.');
            }

            $ret = $valid ? ($rows[$pointer] ?? false) : false;
            $pointer++;
            $valid   = ($pointer >= 0 && $pointer < 2);
            $pointer = $valid ? $pointer : 0;

            return $ret;
        });

        $record = $from_array ?
            \Dotclear\Database\StaticRecord::newFromArray($rows) :
            new \Dotclear\Database\StaticRecord($rows, $info);

        return $record;
    }

    protected function setUp(): void
    {
        set_error_handler(static function (int $errno, string $errstr): never {
            throw new Exception($errstr, $errno);
        }, E_USER_WARNING);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    #[DataProvider('dataProviderTest')]
    public function test(string $driver, string $driver_folder, string $syntax): void
    {
        // Sample data
        $rows = [
            [
                'Name' => 'Dotclear',
                'Town' => 'Paris',
                'Age'  => 42,
            ],
            [
                'Name' => 'Wordpress',
                'Town' => 'Chicago',
                'Age'  => 13,
            ],
        ];

        // Mock db_result_seek and db_fetch_assoc
        $valid   = true;
        $pointer = 0;

        $info = [
            'con'  => null,
            'cols' => 3,
            'rows' => 2,
            'info' => [
                'name' => [
                    'Name',
                    'Town',
                    'Age',
                ],
                'type' => [
                    'string',
                    'string',
                    'int',
                ],
            ],
        ];

        $record = $this->createRecord($driver, $driver_folder, $syntax, $rows, $info, $valid, $pointer);

        // Info
        $this->assertEquals(
            2,
            $record->count()
        );
        $this->assertEquals(
            [
                'Name',
                'Town',
                'Age',
            ],
            $record->columns()
        );
        $this->assertFalse(
            $record->isEmpty()
        );
        $this->assertEquals(
            'Dotclear',
            $record->Name
        );
        $this->assertFalse(
            $record->exists('Country')
        );
        $this->assertEquals(
            0,
            $record->index()
        );
        $this->assertFalse(
            $record->index(99)
        );
        $this->assertTrue(
            $record->index(1)
        );
        $this->assertEquals(
            [
                [
                    'Name' => 'Dotclear',
                    'Town' => 'Paris',
                    'Age'  => 42,
                ],
                [
                    'Name' => 'Wordpress',
                    'Town' => 'Chicago',
                    'Age'  => 13,
                ],
            ],
            $record->rows()
        );
        $this->assertEquals(
            13,
            $record->Age
        );

        $record->set('Age', 14);

        $this->assertEquals(
            14,
            $record->Age
        );

        $record->sort('Age', 'asc');
        $record->index(0);

        $this->assertEquals(
            'Wordpress',
            $record->Name
        );

        $record->sort('Age', 'desc');
        $record->index(0);

        $this->assertEquals(
            'Dotclear',
            $record->Name
        );

        $record->sort('Name', 'asc');
        $record->index(0);

        $this->assertEquals(
            'Dotclear',
            $record->Name
        );

        $record->lexicalSort('Name', 'asc');
        $record->index(0);

        $this->assertEquals(
            'Dotclear',
            $record->Name
        );

        $record->lexicalSort('Name', 'desc');
        $record->index(0);

        $this->assertEquals(
            'Wordpress',
            $record->Name
        );

        $record->lexicalSort('Age', 'asc');
        $record->index(0);

        $this->assertEquals(
            'Wordpress',
            $record->Name
        );

        // From array

        $record = $this->createRecord($driver, $driver_folder, $syntax, $rows, $info, $valid, $pointer, true);

        $this->assertEquals(
            2,
            $record->count()
        );
        $this->assertFalse(
            $record->isEmpty()
        );
        $this->assertEquals(
            'Dotclear',
            $record->Name
        );
        $this->assertFalse(
            $record->exists('Country')
        );
        $this->assertEquals(
            0,
            $record->index()
        );
        $this->assertEquals(
            [
                [
                    'Name' => 'Dotclear',
                    'Town' => 'Paris',
                    'Age'  => 42,
                ],
                [
                    'Name' => 'Wordpress',
                    'Town' => 'Chicago',
                    'Age'  => 13,
                ],
            ],
            $record->rows()
        );

        // From null

        $rows   = null;
        $record = $this->createRecord($driver, $driver_folder, $syntax, $rows, $info, $valid, $pointer, true);

        $this->assertEquals(
            0,
            $record->count()
        );
        $this->assertTrue(
            $record->isEmpty()
        );
        $this->assertNull(
            $record->Name
        );
        $this->assertFalse(
            $record->exists('Country')
        );
        $this->assertEquals(
            0,
            $record->index()
        );
        $this->assertEquals(
            [],
            $record->rows()
        );
    }

    /**
     * @return list<array>
     */
    public static function dataProviderTest(): array
    {
        return [
            // driver, driver_foler, syntax
            ['mysqli', 'Mysqli', 'mysql'],
            ['mysqlimb4', 'Mysqlimb4', 'mysql'],
            ['pgsql', 'Pgsql', 'postgresql'],
            ['pdosqlite', 'PdoSqlite', 'sqlite'],
            ['pdomysql', 'PdoMysql', 'mysql'],
            ['pdomysqlmb4', 'PdoMysqlMb4', 'mysql'],
            ['pdopgsql', 'PdoPgsql', 'postgresql'],
        ];
    }
}
