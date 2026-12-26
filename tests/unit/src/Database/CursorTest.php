<?php

declare(strict_types=1);

namespace Dotclear\Tests\Database;

use Dotclear\Database\AbstractHandler;
use Dotclear\Exception\DatabaseException;
use Dotclear\Interface\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CursorTest extends TestCase
{
    /**
     * @param class-string<AbstractHandler> $handlerClass
     * @param list<non-empty-string>        $methods
     */
    private function createHandlerMock(string $handlerClass, array $methods): AbstractHandler & ConnectionInterface & MockObject
    {
        return $this->getMockBuilder($handlerClass)
            ->disableOriginalConstructor()
            ->onlyMethods($methods)
            ->getMock();
    }

    private function getConnection(string $driver, string $driver_folder, string $syntax): AbstractHandler & ConnectionInterface & MockObject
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
        $mock->method('escapeStr')->willReturnCallback(fn (string $str): string => addslashes($str));
        $mock->method('driver')->willReturn($driver);
        $mock->method('syntax')->willReturn($syntax);

        return $mock;
    }

    #[DataProvider('dataProviderTest')]
    public function test(string $driver, string $driver_folder, string $syntax): void
    {
        $con    = $this->getConnection($driver, $driver_folder, $syntax);
        $cursor = new \Dotclear\Database\Cursor($con, 'dc_table');

        $this->assertFalse(
            $cursor->isField('Name')
        );

        $cursor->setField('Name', 'Dotclear');

        $this->assertEquals(
            'Dotclear',
            $cursor->getField('Name')
        );

        $cursor->setField('Town', 'Paris');

        $this->assertEquals(
            'Paris',
            $cursor->getField('Town')
        );

        $cursor->setField('Age', 42);

        $this->assertEquals(
            42,
            $cursor->getField('Age')
        );

        $cursor->unsetField('Town');

        $this->assertFalse(
            $cursor->isField('Town')
        );

        $this->assertEquals(
            'INSERT INTO dc_table (Name,Age) VALUES (\'Dotclear\',42)',
            $this->normalizeSQL($cursor->getInsert())
        );

        $this->assertTrue(
            $cursor->insert()
        );

        $this->assertEquals(
            'UPDATE dc_table SET Name = \'Dotclear\',Age = 42 WHERE Name = \'Dotclear\'',
            $this->normalizeSQL($cursor->getUpdate(' WHERE Name = \'Dotclear\''))
        );

        $this->assertTrue(
            $cursor->update(' WHERE Name = \'Dotclear\'')
        );

        $cursor->setField('Data', ['AVG(Age)']);
        $cursor->setField('Void', null);

        $this->assertEquals(
            'INSERT INTO dc_table (Name,Age,Data,Void) VALUES (\'Dotclear\',42,\'AVG(Age)\',NULL)',
            $this->normalizeSQL($cursor->getInsert())
        );

        $cursor->setTable('');
        $cursor->clean();

        $this->assertFalse(
            $cursor->isField('Name')
        );
        $this->assertNull(
            $cursor->getField('Unknown')
        );
    }

    #[DataProvider('dataProviderTest')]
    public function testInsertError(string $driver, string $driver_folder, string $syntax): void
    {
        $con    = $this->getConnection($driver, $driver_folder, $syntax);
        $cursor = new \Dotclear\Database\Cursor($con, '');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageIsOrContains('No table name.');

        $cursor->insert();
    }

    #[DataProvider('dataProviderTest')]
    public function testUpdateError(string $driver, string $driver_folder, string $syntax): void
    {
        $con    = $this->getConnection($driver, $driver_folder, $syntax);
        $cursor = new \Dotclear\Database\Cursor($con, '');

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessageIsOrContains('No table name.');

        $cursor->update('');
    }

    #[DataProvider('dataProviderTest')]
    public function testTypedFieldAccessors(string $driver, string $driver_folder, string $syntax): void
    {
        $con    = $this->getConnection($driver, $driver_folder, $syntax);
        $cursor = new \Dotclear\Database\Cursor($con, 'dc_table');

        $cursor->setStrField('name', 'Dotclear');
        $cursor->setIntField('count', 42);
        $cursor->setFloatField('ratio', 1.25);
        $cursor->setBoolField('enabled', true);
        $cursor->setBoolField('disabled', null);
        $cursor->setField('expression', ['COUNT(*)', 'ignored']);

        $this->assertSame('Dotclear', $cursor->strField('name'));
        $this->assertSame(42, $cursor->intField('count'));
        $this->assertSame(1.25, $cursor->floatField('ratio'));
        $this->assertTrue($cursor->boolField('enabled'));
        $this->assertFalse($cursor->boolField('disabled'));
        $this->assertNull($cursor->boolField('disabled', true));
        $this->assertSame('COUNT(*)', $cursor->getField('expression'));
        $this->assertSame('', $cursor->strField('missing'));
        $this->assertNull($cursor->strField('missing', true));
        $this->assertSame(0, $cursor->intField('missing'));
        $this->assertNull($cursor->intField('missing', true));
        $this->assertSame(0.0, $cursor->floatField('missing'));
        $this->assertNull($cursor->floatField('missing', true));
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

    protected function normalizeSQL(string $str, bool $comma = true): string
    {
        if ($comma) {
            $str = str_replace(', ', ',', $str);
        }

        return trim(str_replace(["\n", "\r"], '', $str));
    }
}
