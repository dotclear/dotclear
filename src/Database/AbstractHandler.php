<?php

/**
 * @package Dotclear
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Database;

use Dotclear\Exception\DatabaseException;
use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Interface\Database\SchemaInterface;

/**
 * @brief   Database handler abstraction
 */
abstract class AbstractHandler implements ConnectionInterface
{
    /**
     * Driver name
     */
    protected string $__driver = '';

    /**
     * Syntax name
     */
    protected string $__syntax = '';

    /**
     * Database driver version
     */
    protected string $__version;

    /**
     * Database driver handle (resource)
     *
     * @var mixed   $__link
     */
    protected $__link;

    /**
     * Database tables prefix.
     */
    protected string $__prefix = '';

    /**
     * Last result resource link
     *
     * @var mixed   $__last_result
     */
    protected $__last_result;

    /**
     * Database name
     */
    protected string $__database;

    /**
     * Transaction in progress flag
     */
    protected bool $__transaction;

    /**
     * Constructs a new instance.
     *
     * @param string    $host        Database hostname
     * @param string    $database    Database name
     * @param string    $user        User ID
     * @param string    $password    Password
     * @param bool      $persistent  Persistent connection
     */
    public function __construct(string $host, string $database, string $user = '', #[\SensitiveParameter] string $password = '', bool $persistent = false, string $prefix = '')
    {
        if ($this->__driver === '') {
            $this->__driver = static::HANDLER_DRIVER;
        }

        if ($this->__syntax === '') {
            $this->__syntax = static::HANDLER_SYNTAX;
        }

        if ($persistent) {
            $this->__link = $this->db_pconnect($host, $user, $password, $database);
        } else {
            $this->__link = $this->db_connect($host, $user, $password, $database);
        }

        $this->__version  = $this->db_version($this->__link);
        $this->__database = $database;

        if ($prefix !== '') {
            $this->__prefix = $this->db_search_path($this->__link, $prefix);
        }

        $this->__transaction = false;
    }

    public static function precondition(): void
    {
        // by default do not throw Exception for backward compatibility to dc < 2.36
    }

    public function close(): void
    {
        $this->db_close($this->__link);
    }

    public function driver(): string
    {
        return $this->__driver;
    }

    public function schema(): SchemaInterface
    {
        // If handler does not provide method schema(), we try a class named Schema in same namespace
        $class = substr(static::class, 0, (int) strrpos(static::class, '\\')) . '\\Schema';

        if (!class_exists($class) || !is_subclass_of($class, SchemaInterface::class)) {
            throw new DatabaseException('Undefined database schema handler');
        }

        return new $class($this);
    }

    public function syntax(): string
    {
        return $this->__syntax;
    }

    public function version(): string
    {
        return $this->__version;
    }

    public function prefix(): string
    {
        return $this->__prefix;
    }

    public function database(): string
    {
        return $this->__database;
    }

    public function link()
    {
        return $this->__link;
    }

    public function select(string $sql): Record
    {
        $start  = Profiler::start();
        $result = $this->db_query($this->__link, $sql);

        $this->__last_result = &$result;

        $info = [
            'con'  => &$this,
            'cols' => $this->db_num_fields($result),
            'rows' => $this->db_num_rows($result),
            'info' => [
                'name' => [],
                'type' => [],
            ],
        ];
        for ($i = 0; $i < $info['cols']; $i++) {
            $info['info']['name'][] = $this->db_field_name($result, $i);
            $info['info']['type'][] = $this->db_field_type($result, $i);
        }

        Profiler::stop($start, $sql, $info['rows']);

        return new Record($result, $info);
    }

    public function nullRecord(): Record
    {
        $result = null;

        $info = [
            'con'  => &$this,
            'cols' => 0, // no fields
            'rows' => 0, // no rows,
            'info' => [
                'name' => [],
                'type' => [],
            ],
        ];

        return new Record($result, $info);
    }

    public function execute(string $sql): bool
    {
        $start  = Profiler::start();
        $result = $this->db_exec($this->__link, $sql);

        $this->__last_result = &$result;

        Profiler::stop($start, $sql);

        return true;
    }

    public function begin(): void
    {
        $this->execute('BEGIN');
        $this->__transaction = true;
    }

    public function commit(): void
    {
        $this->execute('COMMIT');
        $this->__transaction = false;
    }

    public function rollback(): void
    {
        $this->execute('ROLLBACK');
        $this->__transaction = false;
    }

    public function writeLock(string $table): void
    {
        if (!$this->__transaction) {
            $this->db_write_lock($table);
        }
    }

    public function unlock(): void
    {
        if (!$this->__transaction) {
            $this->db_unlock();
        }
    }

    public function vacuum(string $table): void
    {
    }

    public function changes(): int
    {
        return $this->db_changes($this->__link, $this->__last_result);
    }

    public function error()
    {
        return $this->db_last_error($this->__link);
    }

    public function dateFormat(string $field, string $pattern): string
    {
        return
            'TO_CHAR(' . $field . ',' . "'" . $this->escapeStr($pattern) . "')";
    }

    public function limit(array|int|string $arg1, null|int|string $arg2 = null): string
    {
        $offset = null;

        if (is_array($arg1)) {
            if (count($arg1) === 1) {
                // Limit as only parameter
                $limit = is_numeric($limit = $arg1[0]) ? (int) $limit : null;
            } else {
                // Offset and limit are given
                $offset = is_numeric($offset = $arg1[0]) ? (int) $offset : null;
                $limit  = is_numeric($limit = $arg1[1]) ? (int) $limit : null;
            }
        } elseif ($arg2 === null) {
            // Limit as only parameter
            $limit = is_numeric($limit = $arg1) ? (int) $limit : null;
        } else {
            // Offset and limit are given
            $offset = is_numeric($offset = $arg1) ? (int) $offset : null;
            $limit  = is_numeric($limit = $arg2) ? (int) $limit : null;
        }

        if ($limit === null) {
            return '';
        }

        return $offset === null ? ' LIMIT ' . $limit . ' ' : ' LIMIT ' . $limit . ' OFFSET ' . $offset . ' ';
    }

    public function in(array|string|int|null $in): string
    {
        if (is_null($in)) {
            return ' IN (NULL) ';
        }

        if (is_string($in)) {
            return " IN ('" . $this->escapeStr($in) . "') ";
        }

        if (is_array($in)) {
            $list = [];

            foreach ($in as $value) {
                if (is_null($value)) {
                    $list[] = 'NULL';
                } elseif (is_string($value)) {
                    $list[] = "'" . $this->escapeStr($value) . "'";
                } elseif (is_int($value)) {
                    $list[] = $value;
                }
            }

            return ' IN (' . implode(',', $list) . ') ';
        }

        return ' IN (' . $in . ') ';
    }

    public function orderBy(array|string ...$args): string
    {
        $res     = [];
        $default = [
            'order'   => '',
            'collate' => false,
        ];
        foreach ($args as $v) {
            if (is_string($v)) {
                $res[] = $v;
            } elseif (!empty($v['field'])) {
                $v     = array_merge($default, $v);
                $order = strtoupper($v['order']);
                $order = ($order === 'DESC' ? $order : '');
                $res[] = ($v['collate'] ? 'LOWER(' . $v['field'] . ')' : $v['field']) . ' ' . $order;
            }
        }

        return $res === [] ? '' : ' ORDER BY ' . implode(',', $res) . ' ';
    }

    public function lexFields(array|string ...$args): string
    {
        $res = [];
        $fmt = 'LOWER(%s)';
        foreach ($args as $v) {
            if (is_string($v)) {
                $res[] = sprintf($fmt, $v);
            } else {
                $res = array_map(fn (string $i): string => sprintf($fmt, $i), $v);
            }
        }

        return implode(',', $res);
    }

    public function concat(string ...$args): string
    {
        return implode(' || ', $args);
    }

    public function escape($i): string|array
    {
        if (is_array($i)) {
            foreach ($i as $k => $s) {
                $i[$k] = is_scalar($s) ? $this->escapeStr((string) $s) : '';
            }

            return $i;
        }

        return $this->escapeStr($i);
    }

    public function escapeStr(string $str): string
    {
        return $this->db_escape_string($str, $this->__link);
    }

    public function escapeSystem(string $str): string
    {
        return '"' . $str . '"';
    }

    public function openCursor(string $table): Cursor
    {
        return new Cursor($this, $table);
    }

    /**
     * Format a value to be put in a SQL query
     *
     * Note that this method will return an empty string (unquoted) if type of $value is not managed
     *
     * @param  mixed  $value The value to use
     */
    public function formatValue(mixed $value): string
    {
        if (is_array($value)) {
            // Use only first item in array
            $value = $value[0];
        }

        return match (gettype($value)) {
            'boolean' => $value ? '1' : '0',    // PostgreSQL, MySQL and SQLite may use 1 or 0 for boolean value
            'integer' => (string) $value,
            'double'  => (string) $value,
            'string'  => $value,
            'NULL'    => 'NULL',
            default   => '',
        };
    }
}
