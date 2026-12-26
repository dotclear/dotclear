<?php

declare(strict_types=1);

namespace Dotclear\Tests\Database\Statement;

use Exception;
use Dotclear\Interface\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class JoinStatementTest extends TestCase
{
    private function getConnection(string $driver, string $driver_folder, string $syntax): ConnectionInterface & MockObject
    {
        // Build a mock handler for the driver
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
                'escapeStr',
                'driver',
                'syntax',
                'execute',
            ])
            ->getMock();

        // Common return values
        $mock->method('link')->willReturn($mock);
        $mock->method('escapeStr')->willReturnCallback(fn (string $str): string => addslashes($str));
        $mock->method('driver')->willReturn($driver);
        $mock->method('syntax')->willReturn($syntax);
        $mock->method('execute')->willReturn(true);

        return $mock;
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
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\JoinStatement($con, $syntax);

        $sql
            ->type('INNER')
            ->from('T')
            ->where($sql->isNull('F'))
            ->cond('OR G = 42')
            ->sql('AND H = 0')
        ;

        $this->assertEquals(
            'INNER JOIN T ON F IS NULL OR G = 42 AND H = 0',
            $sql->statement()
        );

        $sql
            ->left()
        ;

        $this->assertEquals(
            'LEFT JOIN T ON F IS NULL OR G = 42 AND H = 0',
            $sql->statement()
        );

        $sql
            ->right()
        ;

        $this->assertEquals(
            'RIGHT JOIN T ON F IS NULL OR G = 42 AND H = 0',
            $sql->statement()
        );

        $sql
            ->inner()
        ;

        $this->assertEquals(
            'INNER JOIN T ON F IS NULL OR G = 42 AND H = 0',
            $sql->statement()
        );
    }

    #[DataProvider('dataProviderTest')]
    public function testNoFrom(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\JoinStatement($con, $syntax);

        $sql
            ->type('INNER')
            ->where($sql->isNull('F'))
        ;

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('Undefined array key 0');
        $this->expectExceptionMessageIsOrContains('SQL JOIN requires a FROM source');

        $sql->statement();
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
