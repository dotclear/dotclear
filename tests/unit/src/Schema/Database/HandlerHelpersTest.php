<?php

declare(strict_types=1);

namespace Dotclear\Tests\Schema\Database;

use Dotclear\Schema\Database\Mysqli\Handler as MysqliHandler;
use Dotclear\Schema\Database\Mysqlimb4\Handler as Mysqlimb4Handler;
use Dotclear\Schema\Database\PdoMysql\Handler as PdoMysqlHandler;
use Dotclear\Schema\Database\PdoMysqlMb4\Handler as PdoMysqlMb4Handler;
use Dotclear\Schema\Database\PdoPgsql\Handler as PdoPgsqlHandler;
use Dotclear\Schema\Database\PdoSqlite\Handler as PdoSqliteHandler;
use Dotclear\Schema\Database\Pgsql\Handler as PgsqlHandler;
use Dotclear\Schema\Database\Mysqli\Handler as MysqliBaseHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class MysqliHandlerProbe extends MysqliHandler
{
    public function convertType(string $id): string
    {
        return $this->_convert_types($id);
    }
}

class PdoMysqlHandlerProbe extends PdoMysqlHandler
{
    public function convertType(string $id): string
    {
        return $this->_convert_types($id);
    }
}

class HandlerHelpersTest extends TestCase
{
    public function testHandlerSqlFormatting(): void
    {
        $mysqli = (new ReflectionClass(MysqliHandlerProbe::class))->newInstanceWithoutConstructor();
        $this->assertSame("DATE_FORMAT(created,'%Y-%m-%i')", $mysqli->dateFormat('created', '%Y-%m-%M'));
        $this->assertSame(' ORDER BY title COLLATE utf8_unicode_ci DESC,id ', $mysqli->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc'], 'id'));
        $this->assertSame('title COLLATE utf8_unicode_ci,id COLLATE utf8_unicode_ci', $mysqli->lexFields(['title', 'id']));
        $this->assertSame('CONCAT(a,b)', $mysqli->concat('a', 'b'));
        $this->assertSame('`table`', $mysqli->escapeSystem('table'));
        $this->assertSame('unknown', $mysqli->convertType('999'));
        $this->assertSame('int', $mysqli->convertType('3'));
        $this->assertSame('real', $mysqli->convertType('246'));

        $mysqlmb4 = (new ReflectionClass(Mysqlimb4Handler::class))->newInstanceWithoutConstructor();
        $this->assertSame(' ORDER BY title COLLATE utf8mb4_unicode_ci DESC ', $mysqlmb4->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('title COLLATE utf8mb4_unicode_ci', $mysqlmb4->lexFields('title'));

        $pgsql = (new ReflectionClass(PgsqlHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame("TO_CHAR(created,'YYYY-MM-DD HH24:MI:SS')", $pgsql->dateFormat('created', '%Y-%m-%d %H:%M:%S'));
        $this->assertSame(' ORDER BY LOWER(title) DESC ', $pgsql->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('LOWER(title),LOWER(id)', $pgsql->lexFields(['title', 'id']));

        $sqlite = (new ReflectionClass(PdoSqliteHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame("strftime('%Y',created)", $sqlite->dateFormat('created', '%Y'));
        $this->assertSame(' ORDER BY LOWER(title) DESC ', $sqlite->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('LOWER(title)', $sqlite->lexFields('title'));
        $now = $sqlite->now();
        $this->assertIsString($now);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $now);

        $pdopgsql = (new ReflectionClass(PdoPgsqlHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame("TO_CHAR(created,'YYYY-MM-DD HH24:MI:SS')", $pdopgsql->dateFormat('created', '%Y-%m-%d %H:%M:%S'));
        $this->assertSame('LOWER(title)', $pdopgsql->lexFields('title'));
    }

    public function testPdoHandlerDsnFormatting(): void
    {
        $mysql = (new ReflectionClass(PdoMysqlHandler::class))->newInstanceWithoutConstructor();
        $mysqlMb4 = (new ReflectionClass(PdoMysqlMb4Handler::class))->newInstanceWithoutConstructor();
        $pgsql = (new ReflectionClass(PdoPgsqlHandler::class))->newInstanceWithoutConstructor();
        $sqlite = (new ReflectionClass(PdoSqliteHandler::class))->newInstanceWithoutConstructor();

        $this->assertSame('mysql:host=db;port=3307;dbname=site;user=user;password=pass;charset=utf8;', $mysql->db_dsn('db:3307', 'user', 'pass', 'site'));
        $this->assertSame('mysql:host=db;port=3307;dbname=site;user=user;password=pass;charset=utf8mb4;', $mysqlMb4->db_dsn('db:3307', 'user', 'pass', 'site'));
        $this->assertSame('pgsql:host=db;port=5432;dbname=site;user=user;password=pass;', $pgsql->db_dsn('db:5432', 'user', 'pass', 'site'));
        $this->assertSame('sqlite::memory:', $sqlite->db_dsn('', '', '', ':memory:'));
    }

    public function testDriverFallbackPathsWithoutLiveConnections(): void
    {
        $mysqli = (new ReflectionClass(MysqliBaseHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame('', $mysqli->db_version(null));
        $this->assertSame('path', $mysqli->db_search_path(null, 'path'));
        $this->assertNull($mysqli->db_query(null, 'SELECT 1'));
        $this->assertNull($mysqli->db_exec(null, 'SELECT 1'));
        $this->assertSame(0, $mysqli->db_num_fields(null));
        $this->assertSame(0, $mysqli->db_num_rows(null));
        $this->assertSame('', $mysqli->db_field_name(null, 0));
        $this->assertSame('', $mysqli->db_field_type(null, 0));
        $this->assertFalse($mysqli->db_fetch_assoc(null));
        $this->assertFalse($mysqli->db_result_seek(null, 0));
        $this->assertSame(0, $mysqli->db_changes(null, null));
        $this->assertFalse($mysqli->db_last_error(null));
        $this->assertSame("a\\'b", $mysqli->db_escape_string("a'b"));

        $pgsql = (new ReflectionClass(PgsqlHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame('path', $pgsql->db_search_path(null, 'path'));
        $this->assertNull($pgsql->db_query(null, 'SELECT 1'));
        $this->assertNull($pgsql->db_exec(null, 'SELECT 1'));
        $this->assertSame(0, $pgsql->db_num_fields(null));
        $this->assertSame(0, $pgsql->db_num_rows(null));
        $this->assertSame('', $pgsql->db_field_name(null, 0));
        $this->assertSame('', $pgsql->db_field_type(null, 0));
        $this->assertFalse($pgsql->db_fetch_assoc(null));
        $this->assertFalse($pgsql->db_result_seek(null, 0));
        $this->assertSame(0, $pgsql->db_changes(null, null));
        $this->assertFalse($pgsql->db_last_error(null));
        $this->assertSame("a\\'b", $pgsql->db_escape_string("a'b"));

        $pdoMysql = (new ReflectionClass(PdoMysqlHandlerProbe::class))->newInstanceWithoutConstructor();
        $this->assertSame('', $pdoMysql->db_field_type(null, 0));
        $this->assertSame("DATE_FORMAT(created,'%i')", $pdoMysql->dateFormat('created', '%M'));
        $this->assertSame(' ORDER BY title COLLATE utf8_unicode_ci DESC ', $pdoMysql->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('id COLLATE utf8_unicode_ci', $pdoMysql->lexFields('id'));
        $this->assertSame('CONCAT(a,b)', $pdoMysql->concat('a', 'b'));
        $this->assertSame('`items`', $pdoMysql->escapeSystem('items'));
        $this->assertSame('int', $pdoMysql->convertType('3'));
        $this->assertSame('unknown', $pdoMysql->convertType('999'));

        $pdoMysqlMb4 = (new ReflectionClass(PdoMysqlMb4Handler::class))->newInstanceWithoutConstructor();
        $this->assertSame(' ORDER BY title COLLATE utf8mb4_unicode_ci DESC ', $pdoMysqlMb4->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('title COLLATE utf8mb4_unicode_ci', $pdoMysqlMb4->lexFields('title'));

        $pdoPgsql = (new ReflectionClass(PdoPgsqlHandler::class))->newInstanceWithoutConstructor();
        $this->assertSame('path.table', $pdoPgsql->db_search_path(null, 'path.table'));
        $this->assertSame(' ORDER BY LOWER(title) DESC ', $pdoPgsql->orderBy(['field' => 'title', 'collate' => true, 'order' => 'desc']));
        $this->assertSame('LOWER(id)', $pdoPgsql->lexFields('id'));
    }
}
