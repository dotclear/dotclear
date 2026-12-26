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
class UpdateStatementTest extends TestCase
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
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $sql
            ->ref('client')
            ->reference('client')
            ->fields(['prenom', 'nom', 'ville', 'age'])
            ->values(['Rébecca', 'Armand', 'Saint-Didier-des-Bois', 24])
            ->where('id = 2')
            ->cond('AND ' . $sql->isNull('super'))
            ->sql('OR (group = 0)')
        ;

        $this->assertEquals(
            'UPDATE client SET prenom = \'Rébecca\', nom = \'Armand\', ville = \'Saint-Didier-des-Bois\', age = 24 WHERE id = 2 AND super IS NULL OR (group = 0)',
            $sql->statement()
        );

        $this->assertEquals(
            'WHERE id = 2 AND super IS NULL OR (group = 0)',
            $sql->whereStatement()
        );

        $sql
            ->values('Irma', true)
        ;

        $this->assertEquals(
            'UPDATE client SET prenom = \'Irma\' WHERE id = 2 AND super IS NULL OR (group = 0)',
            $sql->statement()
        );

        $sql
            ->sets('age = 13')
        ;

        $this->assertEquals(
            'UPDATE client SET prenom = \'Irma\', age = 13 WHERE id = 2 AND super IS NULL OR (group = 0)',
            $sql->statement()
        );
    }

    #[DataProvider('dataProviderTest')]
    public function testSetValueExpressionAndRaw(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $sql
            ->reference('MyTable')
            ->setValue('name', 'Rébecca')
            ->setValue('age', 24)
            ->setExpression('updated_at', 'CURRENT_TIMESTAMP')
            ->setRaw('cat_lft', $sql->minus($sql->min('cat_lft'), 1))
            ->setExpression(
                'cat_rgt',
                $sql->caseWhen(
                    [$sql->betweenExpression('cat_rgt', '1', '5') => $sql->plus('cat_rgt', 1)],
                    'cat_rgt'
                )
            )
        ;

        $this->assertEquals(
            "UPDATE MyTable SET name = 'Rébecca', age = 24, updated_at = CURRENT_TIMESTAMP, cat_lft = MIN(cat_lft) - 1, cat_rgt = CASE WHEN cat_rgt BETWEEN 1 AND 5 THEN cat_rgt + 1 ELSE cat_rgt END",
            $sql->statement()
        );
    }

    #[DataProvider('dataProviderTest')]
    public function testNoFields(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $sql
            ->ref('client')
            ->sets('age = 13')
            ->cond('AND ' . $sql->isNull('super'))
        ;

        if ($syntax !== 'sqlite') {
            $this->assertEquals(
                'UPDATE client SET age = 13 WHERE TRUE AND super IS NULL',
                $sql->statement()
            );
        } else {
            $this->assertEquals(
                'UPDATE client SET age = 13 WHERE 1 AND super IS NULL',
                $sql->statement()
            );
        }
    }

    #[DataProvider('dataProviderTest')]
    public function testNoWhere(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $sql
            ->ref('client')
            ->reference('client')
            ->fields(['prenom', 'nom', 'ville', 'age'])
            ->values(['Rébecca', 'Armand', 'Saint-Didier-des-Bois', 24])
            ->cond('AND ' . $sql->isNull('super'))
        ;

        if ($syntax !== 'sqlite') {
            $this->assertEquals(
                'UPDATE client SET prenom = \'Rébecca\', nom = \'Armand\', ville = \'Saint-Didier-des-Bois\', age = 24 WHERE TRUE AND super IS NULL',
                $sql->statement()
            );
        } else {
            $this->assertEquals(
                'UPDATE client SET prenom = \'Rébecca\', nom = \'Armand\', ville = \'Saint-Didier-des-Bois\', age = 24 WHERE 1 AND super IS NULL',
                $sql->statement()
            );
        }

        if ($syntax !== 'sqlite') {
            $this->assertEquals(
                'WHERE TRUE AND super IS NULL',
                $sql->whereStatement()
            );
        } else {
            $this->assertEquals(
                'WHERE 1 AND super IS NULL',
                $sql->whereStatement()
            );
        }
    }

    #[DataProvider('dataProviderTest')]
    public function testNoFrom(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('Undefined array key 0');
        $this->expectExceptionMessageIsOrContains('SQL UPDATE requires a FROM source');

        $sql->statement();
    }

    #[DataProvider('dataProviderTest')]
    public function testRun(string $driver, string $driver_folder, string $syntax): void
    {
        $con = $this->getConnection($driver, $driver_folder, $syntax);
        $sql = new \Dotclear\Database\Statement\UpdateStatement($con, $syntax);

        $sql
            ->from('MyTable')
        ;

        $this->assertTrue(
            $sql->run()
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
