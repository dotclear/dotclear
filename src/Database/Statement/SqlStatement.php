<?php

/**
 * @package Dotclear
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Database\Statement;

use Dotclear\App;
use Dotclear\Exception\DatabaseException;
use Dotclear\Interface\Database\ConnectionInterface;

/**
 * @class SqlStatement
 *
 * SQL query statement builder
 */
class SqlStatement
{
    // Constants

    /**
     * Use AS for aliases anywhere (if true) else only for SQLite syntax (if false)
     *
     * @see SqlStatement::alias()
     * @see SqlStatement::as()
     * @see SqlStatement::count()
     * @see SqlStatement::avg()
     * @see SqlStatement::min()
     * @see SqlStatement::max()
     * @see SqlStatement::sum()
     *
     * @var        bool     VERBOSE_SQL_ALIAS
     */
    protected const VERBOSE_SQL_ALIAS = false;

    // Properties

    /**
     * DB handle
     */
    protected ?ConnectionInterface $con;

    /**
     * DB SQL syntax
     *
     * should be 'mysql', 'postgresql' or 'sqlite'
     */
    protected string $syntax;

    /**
     * Keyword use between name and its alias
     */
    protected string $_AS;

    /**
     * Stack of fields
     *
     * @var        string[]     $columns
     */
    protected array $columns = [];

    /**
     * Stack of from clauses
     *
     * @var        string[]     $from
     */
    protected array $from = [];

    /**
     * Stack of where clauses
     *
     * @var        string[]     $where
     */
    protected array $where = [];

    /**
     * Additionnal stack of where clauses
     *
     * @var        string[]     $cond
     */
    protected array $cond = [];

    /**
     * Stack of generic SQL clauses
     *
     * @var        string[]     $sql
     */
    protected array $sql = [];

    /**
     * Constructs a new instance.
     *
     * @param      ?ConnectionInterface     $con     The DB handle
     * @param      null|string              $syntax  The syntax
     */
    public function __construct(?ConnectionInterface $con = null, ?string $syntax = null)
    {
        $this->con    = $con    ?? App::db()->con();
        $this->syntax = $syntax ?? ($con instanceof ConnectionInterface ? $con->syntax() : App::db()->con()->syntax());

        // @phpstan-ignore booleanOr.rightAlwaysFalse
        $this->_AS = ($this->syntax === 'sqlite' || self::VERBOSE_SQL_ALIAS ? ' AS ' : ' ');
    }

    /**
     * Magic getter method
     *
     * @param      string  $property  The property
     *
     * @return     mixed   property value if property exists
     */
    #[\ReturnTypeWillChange]
    public function __get(string $property): mixed
    {
        if (property_exists($this, $property)) {
            // @phpstan-ignore property.dynamicName (must be reviewed to avoid dynamic variable name, including extended classes)
            return $this->$property;
        }

        trigger_error('Unknown property ' . $property, E_USER_WARNING);

        return null;
    }

    /**
     * Magic setter method
     *
     * @param       string  $property  The property
     * @param       mixed   $value     The value
     *
     * @return      static    self instance, enabling to chain calls
     */
    #[\ReturnTypeWillChange]
    public function __set(string $property, mixed $value)
    {
        if (property_exists($this, $property)) {
            // @phpstan-ignore property.dynamicName (must be reviewed to avoid dynamic variable name, including extended classes)
            $this->$property = $value;
        } else {
            trigger_error('Unknown property ' . $property, E_USER_WARNING);
        }

        // @phpstan-ignore return.void
        return $this;
    }

    /**
     * Magic isset method
     *
     * @param      string  $property  The property
     */
    public function __isset(string $property): bool
    {
        if (property_exists($this, $property)) {
            // @phpstan-ignore property.dynamicName (must be reviewed to avoid dynamic variable name, including extended classes)
            return isset($this->$property);
        }

        return false;
    }

    /**
     * Magic unset method
     *
     * @param      string  $property  The property
     */
    public function __unset(string $property)
    {
        if (property_exists($this, $property)) {
            // @phpstan-ignore property.dynamicName (must be reviewed to avoid dynamic variable name, including extended classes)
            unset($this->$property);
        }
    }

    /**
     * Magic invoke method
     *
     * Alias of statement()
     */
    public function __invoke(): string
    {
        return $this->statement();
    }

    /**
     * Returns a SQL dummy statement
     *
     * @return string the statement
     */
    public function statement(): string
    {
        return '';
    }

    /**
     * Adds column(s)
     *
     * @param null|string|string[]  $c      the column(s)
     * @param boolean               $reset  reset previous column(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function columns(null|string|array $c, bool $reset = false): static
    {
        if ($reset) {
            $this->columns = [];
        }

        if (is_array($c)) {
            $this->columns = [...$this->columns, ...$c];
        } elseif (!is_null($c)) {
            $this->columns[] = $c;
        }

        return $this;
    }

    /**
     * columns() alias
     *
     * @param null|string|string[]  $c      the column(s)
     * @param boolean               $reset  reset previous column(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function fields(null|string|array $c, bool $reset = false): static
    {
        return $this->columns($c, $reset);
    }

    /**
     * columns() alias
     *
     * @param null|string|string[]  $c      the column(s)
     * @param boolean               $reset  reset previous column(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function column(null|string|array $c, bool $reset = false): static
    {
        return $this->columns($c, $reset);
    }

    /**
     * column() alias
     *
     * @param null|string|string[]  $c      the column(s)
     * @param boolean               $reset  reset previous column(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function field(null|string|array $c, bool $reset = false): static
    {
        return $this->column($c, $reset);
    }

    /**
     * Adds FROM clause(s)
     *
     * @param null|string|string[]  $c      the from clause(s)
     * @param boolean               $reset  reset previous from(s) first
     * @param boolean               $first  put the from clause(s) at top of list
     *
     * @return static    self instance, enabling to chain calls
     */
    public function from(null|string|array $c, bool $reset = false, bool $first = false): static
    {
        $filter = fn (string $v): string => trim(ltrim($v, ',')); // Remove comma on beginning of clause(s)

        if ($reset) {
            $this->from = [];
        }

        if (is_array($c)) {
            $c          = array_map($filter, $c);   // Cope with legacy code
            $this->from = $first ? [...$c, ...$this->from] : [...$this->from, ...$c];
        } elseif (!is_null($c)) {
            $c = $filter($c);   // Cope with legacy code
            if ($first) {
                array_unshift($this->from, $c);
            } else {
                $this->from[] = $c;
            }
        }

        return $this;
    }

    /**
     * Adds WHERE clause(s) condition (each will be AND combined in statement)
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous where(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function where(null|string|array $c, bool $reset = false): static
    {
        $filter = fn (string $v): string => (string) preg_replace('/^\s*(AND|OR)\s*/i', '', $v);
        if ($reset) {
            $this->where = [];
        }

        if (is_array($c)) {
            $c           = array_map($filter, $c);      // Cope with legacy code
            $this->where = [...$this->where, ...$c];
        } elseif (!is_null($c)) {
            $c             = $filter($c);   // Cope with legacy code
            $this->where[] = $c;
        }

        return $this;
    }

    /**
     * from() alias
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous where(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function on(null|string|array $c, bool $reset = false): static
    {
        return $this->where($c, $reset);
    }

    /**
     * Adds additional WHERE clause condition(s) (including an operator at beginning)
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous condition(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function cond(null|string|array $c, bool $reset = false): static
    {
        if ($reset) {
            $this->cond = [];
        }

        $c = $this->sanitizeCondition($c);

        if (is_array($c)) {
            $this->cond = [...$this->cond, ...$c];
        } elseif (is_string($c)) {
            $this->cond[] = $c;
        }

        return $this;
    }

    /**
     * @param  array<array-key, string>|string|null  $c
     *
     * @return array<array-key, string>|string|null
     */
    protected function sanitizeCondition(array|string|null $c): array|string|null
    {
        if (is_array($c)) {
            $ret = array_filter($c, fn (string $item): bool => (bool) trim($item));

            return $ret !== [] ? $ret : null;
        }

        if (is_string($c)) {
            $ret = trim($c);

            return $ret !== '' ? $ret : null;
        }

        return null;
    }

    /**
     * Adds additional WHERE AND clause condition(s)
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous condition(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function and(null|string|array $c, bool $reset = false): static
    {
        $c = $this->sanitizeCondition($c);

        if (is_null($c)) {
            return $this;
        }

        return $this->cond(array_map(fn (string $v): string => 'AND ' . $v, is_array($c) ? $c : [$c]), $reset);
    }

    /**
     * Helper to group some AND parts
     *
     * @param null|string|string[]  $c      the parts
     */
    public function andGroup(null|string|array $c): string
    {
        $c = $this->sanitizeCondition($c);

        if (is_null($c)) {
            return '';
        }

        $group = '(' . implode(' AND ', is_array($c) ? $c : [$c]) . ')';

        return $group === '()' ? '' : $group;
    }

    /**
     * Adds additional WHERE OR clause condition(s)
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous condition(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function or(null|string|array $c, bool $reset = false): static
    {
        if (is_array($c) && $c === []) {
            return $this;
        }

        if (is_string($c) && $c === '') {
            return $this;
        }

        return $this->cond(array_map(fn ($v): string => 'OR ' . $v, is_array($c) ? $c : [$c]), $reset);
    }

    /**
     * Helper to group some OR parts
     *
     * @param null|string|string[]  $c      the parts
     */
    public function orGroup(null|string|array $c): string
    {
        $c = $this->sanitizeCondition($c);

        if (is_null($c)) {
            return '';
        }

        $group = '(' . implode(' OR ', is_array($c) ? $c : [$c]) . ')';

        return $group === '()' ? '' : $group;
    }

    /**
     * Adds generic clause(s)
     *
     * @param null|string|string[]  $c      the clause(s)
     * @param boolean               $reset  reset previous generic clause(s) first
     *
     * @return static    self instance, enabling to chain calls
     */
    public function sql(null|string|array $c, bool $reset = false): static
    {
        if ($reset) {
            $this->sql = [];
        }

        if (is_array($c)) {
            $this->sql = [...$this->sql, ...$c];
        } elseif (!is_null($c)) {
            $this->sql[] = $c;
        }

        return $this;
    }

    // Helpers

    /**
     * Escape a value
     *
     * @param      string  $value  The value
     */
    public function escape(string $value): string
    {
        if (!$this->con instanceof ConnectionInterface) {
            throw new DatabaseException('ConnectionInterface instance is missing.');
        }

        return $this->con->escapeStr($value);
    }

    /**
     * Quote and escape a value if necessary (type string)
     *
     * @param      string   $value   The value
     * @param      boolean  $escape  The escape
     */
    public function quote(string $value, bool $escape = true): string
    {
        if (!$this->con instanceof ConnectionInterface) {
            throw new DatabaseException('ConnectionInterface instance is missing.');
        }

        return "'" . ($escape ? $this->con->escapeStr($value) : $value) . "'";
    }

    /**
     * Quote and escape a SQL identifier (table, schema, column, alias).
     *
     * Dotted names are quoted segment by segment; trailing wildcard segments are preserved.
     *
     * @since 2.41
     */
    public function quoteName(string $name): string
    {
        $quote = $this->syntax === 'mysql' ? '`' : '"';

        return implode('.', array_map(
            fn (string $segment): string => $segment === '*'
                ? '*'
                : $quote . str_replace($quote, $quote . $quote, $segment) . $quote,
            explode('.', $name)
        ));
    }

    /**
     * quoteName() alias
     *
     * @since 2.41
     */
    public function quoteIdentifier(string $name): string
    {
        return $this->quoteName($name);
    }

    /**
     * Return a SQL table/column fragment using an alias for a name
     *
     * @param      string  $name   The name (table, field)
     * @param      string  $alias  The alias
     */
    public function alias(string $name, string $alias): string
    {
        return $name . $this->_AS . $alias;
    }

    /**
     * alias() alias
     */
    public function as(string $name, string $alias): string
    {
        return $this->alias($name, $alias);
    }

    /**
     * Return an SQL IN (...) fragment
     *
     * @param null|string|int|array<array-key, int|string|null> $list         The list of values
     * @param string                                            $cast         Cast given not null values to specified type
     */
    public function in(null|string|int|array $list, string $cast = ''): string
    {
        if (!$this->con instanceof ConnectionInterface) {
            throw new DatabaseException('ConnectionInterface instance is missing.');
        }

        if ($cast !== '') {
            switch ($cast) {
                case 'int':
                    if (is_array($list)) {
                        $list = array_map(fn (int|string|null $v): ?int => is_null($v) ? $v : (int) $v, $list);
                    } else {
                        $list = is_null($list) ? null : (int) $list;
                    }

                    break;
                case 'string':
                    if (is_array($list)) {
                        $list = array_map(fn (int|string|null $v): ?string => is_null($v) ? $v : (string) $v, $list);
                    } else {
                        $list = is_null($list) ? null : (string) $list;
                    }

                    break;
            }
        }

        return ' ' . trim($this->con->in($list));
    }

    /**
     * Sanitize a mixed value to be used in a sql->in()
     *
     * @since 2.39
     *
     * @param  mixed  $param The given value
     *
     * @return array<array-key, int|string|null>
     */
    public function sanitizeIn(mixed $param, string $cast = '', bool $null_allowed = true): array
    {
        if (is_null($param) || is_string($param) || is_int($param)) {
            // Make an array if already not
            $list = [$param];
        } elseif (is_array($param)) {
            $list = $param;
        } else {
            // Unmanaged type
            return [];
        }

        $sanitized = [];
        foreach ($list as $value) {
            if ($value === null && !$null_allowed) {
                // Null values are not allowed
                continue;
            }

            if (!is_string($value) && !is_int($value) && !is_null($value)) {
                // Unmanaged type
                continue;
            }

            switch ($cast) {
                case 'int':
                    if (is_numeric($value) || is_null($value)) {
                        $sanitized[] = (int) $value;
                    }

                    break;

                case 'string':
                    $sanitized[] = (string) $value;

                    break;

                default:
                    $sanitized[] = $value;

                    break;
            }
        }

        return $sanitized;
    }

    /**
     * Return an SQL NOT IN (...) fragment
     *
     * @param null|string|int|array<array-key, int|string|null> $list         The list of values
     * @param string                                            $cast         Cast given not null values to specified type
     *
     * @since 2.41
     */
    public function notIn(null|string|int|array $list, string $cast = ''): string
    {
        return ' NOT ' . trim($this->in($list, $cast));
    }

    /**
     * Return an SQL IN (SELECT ...) fragment
     *
     * @param      string             $field  The field
     * @param      SelectStatement    $sql    The sql
     */
    public function inSelect(string $field, SelectStatement $sql): string
    {
        return $field . ' IN (' . $sql->statement() . ')';
    }

    /**
     * Return an SQL NOT IN (SELECT ...) fragment
     *
     * @param      string             $field  The field
     * @param      SelectStatement    $sql    The sql
     *
     * @since 2.41
     */
    public function notInSelect(string $field, SelectStatement $sql): string
    {
        return $field . ' NOT IN (' . $sql->statement() . ')';
    }

    /**
     * Return an SQL formatted date
     *
     * @param   string    $field     Field name
     * @param   string    $pattern   Date format
     */
    public function dateFormat(string $field, string $pattern): string
    {
        if (!$this->con instanceof ConnectionInterface) {
            throw new DatabaseException('ConnectionInterface instance is missing.');
        }

        return $this->con->dateFormat($field, $pattern);
    }

    /**
     * Return an SQL formatted like
     *
     * @param      string  $field    The field
     * @param      string  $pattern  The pattern
     */
    public function like(string $field, string $pattern): string
    {
        return $field . ' LIKE ' . $this->quote($pattern);
    }

    /**
     * Return an SQL BETWEEN clause
     *
     * @param      string  $field  The field
     * @param      mixed   $min    The minimum value
     * @param      mixed   $max    The maximum value
     */
    public function between(string $field, mixed $min, mixed $max): string
    {
        return $field . ' BETWEEN ' . $this->formatValue($min) . ' AND ' . $this->formatValue($max);
    }

    /**
     * Return an SQL BETWEEN clause with SQL expression boundaries
     *
     * Unlike between(), boundaries are not quoted or formatted as values.
     *
     * @param      string  $field  The field
     * @param      string  $min    The minimum SQL expression
     * @param      string  $max    The maximum SQL expression
     *
     * @since 2.41
     */
    public function betweenExpression(string $field, string $min, string $max): string
    {
        return $field . ' BETWEEN ' . $min . ' AND ' . $max;
    }

    /**
     * betweenExpression() alias
     *
     * @since 2.41
     */
    public function betweenRaw(string $field, string $min, string $max): string
    {
        return $this->betweenExpression($field, $min, $max);
    }

    /**
     * Return an SQL NOT BETWEEN clause
     *
     * @since 2.41
     */
    public function notBetween(string $field, mixed $min, mixed $max): string
    {
        return $field . ' NOT BETWEEN ' . $this->formatValue($min) . ' AND ' . $this->formatValue($max);
    }

    /**
     * Return an SQL NOT BETWEEN clause with SQL expression boundaries
     *
     * @since 2.41
     */
    public function notBetweenExpression(string $field, string $min, string $max): string
    {
        return $field . ' NOT BETWEEN ' . $min . ' AND ' . $max;
    }

    /**
     * notBetweenExpression() alias
     *
     * @since 2.41
     */
    public function notBetweenRaw(string $field, string $min, string $max): string
    {
        return $this->notBetweenExpression($field, $min, $max);
    }

    /**
     * Return an SQL formatted REGEXP clause
     *
     * @param      string  $value  The value
     */
    public function regexp(string $value): string
    {
        if ($this->syntax === 'mysql') {
            $clause = "REGEXP '^" . $this->escape(preg_quote($value)) . "[0-9]+$'";
        } elseif ($this->syntax === 'postgresql') {
            $clause = "~ '^" . $this->escape(preg_quote($value)) . "[0-9]+$'";
        } else {
            $clause = "LIKE '" .
                $this->escape((string) preg_replace(['/\%/', '/\_/', '/\!/'], ['!%', '!_', '!!'], $value)) . "%' ESCAPE '!'";
        }

        return ' ' . $clause;
    }

    /**
     * Return an DISTINCT clause
     *
     * @param      string       $field     The field
     */
    public function unique(string $field): string
    {
        return 'DISTINCT ' . $field;
    }

    /**
     * Return an COUNT(...) clause
     *
     * @param      string       $field     The field
     * @param      null|string  $as        Optional alias
     * @param      bool         $unique    Unique values only
     */
    public function count(string $field, ?string $as = null, bool $unique = false): string
    {
        return 'COUNT(' . ($unique ? $this->unique($field) : $field) . ')' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an AVG(...) clause
     *
     * @param      string       $field     The field
     * @param      null|string  $as        Optional alias
     */
    public function avg(string $field, ?string $as = null): string
    {
        return 'AVG(' . $field . ')' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an MAX(...) clause
     *
     * @param      string       $field     The field
     * @param      null|string  $as        Optional alias
     */
    public function max(string $field, ?string $as = null): string
    {
        return 'MAX(' . $field . ')' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an MIN(...) clause
     *
     * @param      string       $field     The field
     * @param      null|string  $as        Optional alias
     */
    public function min(string $field, ?string $as = null): string
    {
        return 'MIN(' . $field . ')' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an SUM(...) clause
     *
     * @param      string       $field     The field
     * @param      null|string  $as        Optional alias
     */
    public function sum(string $field, ?string $as = null): string
    {
        return 'SUM(' . $field . ')' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an SQL arithmetic expression with a value added.
     *
     * @since 2.41
     */
    public function plus(string $expression, int|float|string $value): string
    {
        return $expression . ' + ' . $this->formatValue($value);
    }

    /**
     * Return an SQL arithmetic expression with a value subtracted.
     *
     * @since 2.41
     */
    public function minus(string $expression, int|float|string $value): string
    {
        return $expression . ' - ' . $this->formatValue($value);
    }

    /**
     * Return an SQL CASE WHEN clause
     *
     * @param      array<string, string>  $when  Conditions and result expressions
     * @param      null|string            $else  Optional result expression
     * @param      null|string            $as    Optional alias
     */
    public function caseWhen(array $when, ?string $else = null, ?string $as = null): string
    {
        $str = 'CASE';
        foreach ($when as $condition => $result) {
            $str .= ' WHEN ' . $condition . ' THEN ' . $result;
        }

        if ($else !== null) {
            $str .= ' ELSE ' . $else;
        }

        return $str . ' END' . ($as !== null ? $this->_AS . $as : '');
    }

    /**
     * Return an IS NULL clause
     *
     * @param      string       $field     The field
     *
     * @since 2.41 was protected before
     */
    public function isNull(string $field): string
    {
        return $field . ' IS NULL';
    }

    /**
     * Return an IS NOT NULL clause
     *
     * @param      string       $field     The field
     */
    public function isNotNull(string $field): string
    {
        return $field . ' IS NOT NULL';
    }

    // Protected helpers

    /**
     * Format a value to be put in a SQL query
     *
     * @param  mixed  $value The value to use
     */
    public function formatValue(mixed $value, bool $quoted = true): string
    {
        return match (gettype($value)) {
            'boolean' => $value ? '1' : '0',    // PostgreSQL, MySQL and SQLite may use 1 or 0 for boolean value
            'integer' => (string) $value,
            'double'  => (string) $value,
            'string'  => $quoted && !str_starts_with($value, 'CASE ') ? $this->quote($value) : $value,
            'NULL'    => 'NULL',
            default   => '',
        };
    }

    // Debug helpers

    /**
     * Compare two SQL queries
     *
     * May be used for debugging purpose as:
     *
     * if (!$sql->isSame($sql->statement(), $strReq)) {
     *     trigger_error('SQL statement error: ' . $sql->statement() . ' / ' . $strReq, E_USER_WARNING);
     * }
     *
     * @param      string   $local     The local
     * @param      string   $external  The external
     */
    public function isSame(string $local, string $external): bool
    {
        $filter = function (string $s): string {
            $s        = strtoupper($s);
            $patterns = [
                '\s+' => ' ', // Multiple spaces/tabs -> one space
                ' \)' => ')', // <space>) -> )
                ' ,'  => ',', // <space>, -> ,
                '\( ' => '(', // (<space> -> (
            ];
            foreach ($patterns as $pattern => $replace) {
                $s = (string) preg_replace('!' . $pattern . '!', $replace, $s);
            }

            return trim($s);
        };

        return $filter($local) === $filter($external);
    }

    /**
     * Compare local statement and external one
     *
     * @param      string   $external       The external
     * @param      bool     $trigger_error  True to trigger an error if compare failsl
     * @param      bool     $dump           True to var_dump() all if compare fails
     * @param      bool     $print          True to print_r() all if compare fails
     */
    public function compare(string $external, bool $trigger_error = false, bool $dump = false, bool $print = false): bool
    {
        $str = $this->statement();
        if (!$this->isSame($str, $external)) {
            if ($print) {
                print_r($str);
                print_r($external);
            } elseif ($dump) {
                var_dump($str);
                var_dump($external);
            }

            if ($trigger_error) {
                trigger_error('SQL statement error (internal/external): ' . $str . ' / ' . $external, E_USER_WARNING);
            }

            return false;
        }

        return true;
    }
}
