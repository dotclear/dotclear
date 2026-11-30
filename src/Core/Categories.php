<?php

/**
 * @package Dotclear
 * @subpackage Core
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core;

use Dotclear\Database\Cursor;
use Dotclear\Database\MetaRecord;
use Dotclear\Database\Statement\DeleteStatement;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Database\Statement\SqlStatement;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Exception\BadRequestException;
use Dotclear\Exception\ProcessException;
use Dotclear\Interface\Core\CategoriesInterface;
use Throwable;

/**
 * @brief   Categories handler.
 *
 * Categories nested tree is based on excellent work of Kuzma Feskov
 * (http://php.russofile.ru/ru/authors/sql/nestedsets01/)
 *
 * @since   2.28, categories features have been grouped in this class
 * @since   2.28, container services have been added to constructor
 * @since   2.36, constructor arguments has been replaced by Core instance
 */
class Categories implements CategoriesInterface
{
    /**
     * Table name.
     */
    protected string $table;

    /**
     * Left cat field name (integer type).
     */
    protected string $f_left = 'cat_lft';

    /**
     * Right cat field name (integer type).
     */
    protected string $f_right = 'cat_rgt';

    /**
     * Cat ID field name (integer type).
     */
    protected string $f_id = 'cat_id';

    /**
     * Constructs a new instance.
     *
     * @param   Core    $core   The core container
     */
    public function __construct(
        protected Core $core,
        protected string $blog_id = ''
    ) {
        $this->table = $this->core->db()->con()->prefix() . self::CATEGORY_TABLE_NAME;
    }

    public function createFromBlog(string $blog_id): CategoriesInterface
    {
        return new self($this->core, $blog_id);
    }

    public function openCategoryCursor(): Cursor
    {
        return $this->core->db()->con()->openCursor($this->core->db()->con()->prefix() . self::CATEGORY_TABLE_NAME);
    }

    public function getChildren(int $start = 0, ?int $id = null, string $sort = 'asc', array $fields = [], ?int $max_level = 0): MetaRecord
    {
        $fields = $this->getFields($fields, 'C2.');

        $sql = new SelectStatement();
        $sql
            ->column([
                'C2.' . $this->f_id,
                'C2.' . $this->f_left,
                'C2.' . $this->f_right,
                $sql->count('C1.' . $this->f_id, 'level'),
                trim($fields, ', '),
            ])
            ->from([
                $sql->as($this->table, 'C1'),
                $sql->as($this->table, 'C2'),
            ])
            ->where($sql->betweenExpression('C2.' . $this->f_left, 'C1.' . $this->f_left, 'C1.' . $this->f_right))
            ->where(trim($this->getCondition('', 'C2.')))
            ->where(trim($this->getCondition('', 'C1.')))
            ->group([
                'C2.' . $this->f_id,
                'C2.' . $this->f_left,
                'C2.' . $this->f_right,
                trim($fields, ', '),
            ])
            ->order('C2.' . $this->f_left . ' ' . ($sort === 'asc' ? 'ASC' : 'DESC'));

        if ($start > 0) {
            $sql
                ->from($sql->as($this->table, 'C3'))
                ->where('C3.' . $this->f_id . ' = ' . $start)
                ->where('C1.' . $this->f_left . ' >= C3.' . $this->f_left)
                ->where('C1.' . $this->f_right . ' <= C3.' . $this->f_right)
                ->where(trim($this->getCondition('', 'C3.')));
        }

        if ($id !== null) {
            $sql->having('C2.' . $this->f_id . ' = ' . $id);
        }

        if ($max_level > 0) {
            // Preserve legacy output; a single caller should not combine $id and $max_level.
            $sql->sql('HAVING ' . $sql->count('C1.cat_id') . ' <= ' . $max_level);
        }

        return $sql->select() ?? MetaRecord::newFromArray([]);
    }

    public function getParents(int $id, array $fields = []): MetaRecord
    {
        $sql = new SelectStatement();

        return $sql
            ->column('C1.' . $this->f_id . $this->getFields($fields, 'C1.'))
            ->from([$this->table . ' C1', $this->table . ' C2'])
            ->where('C2.' . $this->f_id . ' = ' . $id)
            ->where('C1.' . $this->f_left . ' < C2.' . $this->f_left)
            ->where('C1.' . $this->f_right . ' > C2.' . $this->f_right)
            ->where(trim($this->getCondition('', 'C2.')))
            ->where(trim($this->getCondition('', 'C1.')))
            ->order('C1.' . $this->f_left . ' ASC')
        ->select() ?? MetaRecord::newFromArray([]);
    }

    public function getParent(int $id, array $fields = []): MetaRecord
    {
        $sql = new SelectStatement();

        return $sql
            ->column('C1.' . $this->f_id . $this->getFields($fields, 'C1.'))
            ->from([$this->table . ' C1', $this->table . ' C2'])
            ->where('C2.' . $this->f_id . ' = ' . $id)
            ->where('C1.' . $this->f_left . ' < C2.' . $this->f_left)
            ->where('C1.' . $this->f_right . ' > C2.' . $this->f_right)
            ->where(trim($this->getCondition('', 'C2.')))
            ->where(trim($this->getCondition('', 'C1.')))
            ->order('C1.' . $this->f_left . ' DESC')
            ->limit(1)
        ->select() ?? MetaRecord::newFromArray([]);
    }

    public function addNode($data, int $target = 0): ?int
    {
        if (!is_array($data) && !($data instanceof Cursor)) {
            throw new BadRequestException('Invalid data block');
        }

        if (is_array($data)) {
            $D    = $data;
            $data = $this->openCategoryCursor();
            foreach ($D as $k => $v) {
                $data->{$k} = $v;
            }

            unset($D);
        }

        # We want to put it at the end
        $this->core->db()->con()->writeLock($this->table);

        try {
            $sql = new SelectStatement();
            $id  = $sql
                ->column($sql->max($this->f_id, 'n_id'))
                ->from($this->table)
            ->select()
            ?->intField('n_id') ?? 0;

            $sql = new SelectStatement();
            $n_r = $sql
                ->column($sql->max($this->f_right, 'n_r'))
                ->from($this->table)
                ->where(trim($this->getCondition('', '')))
            ->select()
            ?->intField('n_r') ?? 0;

            $last = $n_r === 0 ? 1 : $n_r;

            $data->{$this->f_id}    = $id   + 1;
            $data->{$this->f_left}  = $last + 1;
            $data->{$this->f_right} = $last + 2;

            $data->insert();
            $this->core->db()->con()->unlock();

            try {
                $this->setNodeParent($id + 1, $target);

                return is_numeric($data->{$this->f_id}) ? (int) $data->{$this->f_id} : null;
            } catch (Throwable) {
                // We don't mind error in this case
            }
        } catch (Throwable $throwable) {
            $this->core->db()->con()->unlock();

            throw $throwable;
        }

        return null;
    }

    public function updatePosition(int $id, int $left, int $right): void
    {
        $this->core->db()->con()->begin();

        try {
            $sql = new UpdateStatement();
            $sql
                ->reference($this->table)
                ->setValue($this->f_left, $left)
                ->setValue($this->f_right, $right)
                ->where($this->f_id . ' = ' . $id)
                ->where(trim($this->getCondition('', '')))
            ->update();

            $this->core->db()->con()->commit();
        } catch (Throwable $throwable) {
            $this->core->db()->con()->rollback();

            throw $throwable;
        }
    }

    public function deleteNode(int $node, bool $keep_children = true): void
    {
        $rs = $this->getChildren(0, $node);
        if ($rs->isEmpty()) {
            throw new BadRequestException('Node does not exist.');
        }

        $node_left  = $rs->intField($this->f_left);
        $node_right = $rs->intField($this->f_right);

        try {
            $this->core->db()->con()->begin();

            if ($keep_children) {
                $sql = new DeleteStatement();
                $sql
                    ->from($this->table)
                    ->where($this->f_id . ' = ' . $node)
                ->delete();

                $sql = new UpdateStatement();
                $sql
                    ->reference($this->table)
                    ->setExpression(
                        $this->f_right,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_right, (string) $node_left, (string) $node_right) => $sql->minus($this->f_right, 1),
                                $this->f_right . ' > ' . $node_right                                               => $sql->minus($this->f_right, 2),
                            ],
                            $this->f_right
                        )
                    )
                    ->setExpression(
                        $this->f_left,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right) => $sql->minus($this->f_left, 1),
                                $this->f_left . ' > ' . $node_right                                               => $sql->minus($this->f_left, 2),
                            ],
                            $this->f_left
                        )
                    )
                    ->where($this->f_right . ' > ' . $node_left)
                    ->where(trim($this->getCondition('', '')))
                ->update();
            } else {
                $sql = new DeleteStatement();
                $sql
                    ->from($this->table)
                    ->where($sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right))
                ->delete();

                $node_delta = $node_right - $node_left + 1;

                $sql = new UpdateStatement();
                $sql
                    ->reference($this->table)
                    ->setExpression(
                        $this->f_left,
                        $sql->caseWhen(
                            [$this->f_left . ' > ' . $node_left => $sql->minus($this->f_left, $node_delta)],
                            $this->f_left
                        )
                    )
                    ->setExpression(
                        $this->f_right,
                        $sql->caseWhen(
                            [$this->f_right . ' > ' . $node_left => $sql->minus($this->f_right, $node_delta)],
                            $this->f_right
                        )
                    )
                    ->where($this->f_right . ' > ' . $node_right)
                    ->where(trim($this->getCondition('', '')))
                ->update();
            }

            $this->core->db()->con()->commit();
        } catch (Throwable $throwable) {
            $this->core->db()->con()->rollback();

            throw $throwable;
        }
    }

    public function resetOrder(): void
    {
        $sql = new SelectStatement();
        $rs  = $sql
            ->column($this->f_id)
            ->from($this->table)
            ->where(trim($this->getCondition('', '')))
            ->order($this->f_left . ' ASC')
        ->select() ?? MetaRecord::newFromArray([]);

        $lft = 2;
        $this->core->db()->con()->begin();

        try {
            while ($rs->fetch()) {
                $sql = new UpdateStatement();
                $sql
                    ->reference($this->table)
                    ->setValue($this->f_left, $lft++)
                    ->setValue($this->f_right, $lft++)
                    ->where($this->f_id . ' = ' . $rs->intField($this->f_id))
                    ->where(trim($this->getCondition('', '')))
                ->update();
            }

            $this->core->db()->con()->commit();
        } catch (Throwable $throwable) {
            $this->core->db()->con()->rollback();

            throw $throwable;
        }
    }

    public function setNodeParent(int $node, int $target = 0): void
    {
        if ($node === $target) {
            return;
        }

        $rs = $this->getChildren(0, $node);
        if ($rs->isEmpty()) {
            throw new BadRequestException('Node does not exist.');
        }

        $node_left  = $rs->intField($this->f_left);
        $node_right = $rs->intField($this->f_right);
        $node_level = $rs->intField('level');

        if ($target > 0) {
            $rs = $this->getChildren(0, $target);
        } else {
            $sql = new SelectStatement();
            $rs  = $sql
                ->column($sql->as($sql->minus($sql->min($this->f_left), 1), $this->f_left))
                ->column($sql->as($sql->plus($sql->max($this->f_right), 1), $this->f_right))
                ->column($sql->as('0', 'level'))
                ->from($this->table)
                ->where(trim($this->getCondition('', '')))
            ->select() ?? MetaRecord::newFromArray([]);
        }

        $target_left  = $rs->intField($this->f_left);
        $target_right = $rs->intField($this->f_right);
        $target_level = $rs->intField('level');

        if ($node_left === $target_left
            || ($target_left >= $node_left && $target_left <= $node_right)
            || ($node_level === $target_level + 1 && $node_left > $target_left && $node_right < $target_right)
        ) {
            throw new ProcessException('Cannot move tree');
        }

        $sql = new UpdateStatement();
        $sql->reference($this->table);

        if ($target_left < $node_left && $target_right > $node_right && $target_level < $node_level - 1) {
            $offset = (int) ((((float) $target_right - (float) $node_right - (float) $node_level + (float) $target_level) / 2.0) * 2.0) + $node_level - $target_level - 1;

            $size = $node_right - $node_left + 1;

            $sql
                ->setExpression(
                    $this->f_right,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_right, (string) ($node_right + 1), (string) ($target_right - 1)) => $sql->minus($this->f_right, $size),
                            $sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right)                 => $sql->plus($this->f_right, $offset),
                        ],
                        $this->f_right
                    )
                )
                ->setExpression(
                    $this->f_left,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) ($node_right + 1), (string) ($target_right - 1)) => $sql->minus($this->f_left, $size),
                            $sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right)                => $sql->plus($this->f_left, $offset),
                        ],
                        $this->f_left
                    )
                )
                ->where($sql->betweenExpression($this->f_left, (string) ($target_left + 1), (string) ($target_right - 1)));
        } elseif ($target_left < $node_left) {
            $size   = $node_right - $node_left + 1;
            $shift  = $node_left  - $target_right;
            $orLeft = $sql->orGroup([
                $sql->betweenExpression($this->f_left, (string) $target_left, (string) $node_right),
                $sql->betweenExpression($this->f_right, (string) $target_left, (string) $node_right),
            ]);

            $sql
                ->setExpression(
                    $this->f_left,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) $target_right, (string) ($node_left - 1)) => $sql->plus($this->f_left, $size),
                            $sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right)         => $sql->minus($this->f_left, $shift),
                        ],
                        $this->f_left
                    )
                )
                ->setExpression(
                    $this->f_right,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_right, (string) $target_right, (string) $node_left) => $sql->plus($this->f_right, $size),
                            $sql->betweenExpression($this->f_right, (string) $node_left, (string) $node_right)   => $sql->minus($this->f_right, $shift),
                        ],
                        $this->f_right
                    )
                )
                ->where($orLeft);
        } else {
            $size   = $node_right   - $node_left + 1;
            $shift  = $target_right - 1 - $node_right;
            $orLeft = $sql->orGroup([
                $sql->betweenExpression($this->f_left, (string) $node_left, (string) $target_right),
                $sql->betweenExpression($this->f_right, (string) $node_left, (string) $target_right),
            ]);

            $sql
                ->setExpression(
                    $this->f_left,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) $node_right, (string) $target_right) => $sql->minus($this->f_left, $size),
                            $sql->betweenExpression($this->f_left, (string) $node_left, (string) $node_right)    => $sql->plus($this->f_left, $shift),
                        ],
                        $this->f_left
                    )
                )
                ->setExpression(
                    $this->f_right,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_right, (string) ($node_right + 1), (string) ($target_right - 1)) => $sql->minus($this->f_right, $size),
                            $sql->betweenExpression($this->f_right, (string) $node_left, (string) $node_right)                => $sql->plus($this->f_right, $shift),
                        ],
                        $this->f_right
                    )
                )
                ->where($orLeft);
        }

        $sql
            ->where(trim($this->getCondition('', '')))
        ->update();
    }

    public function setNodePosition(int $nodeA, int $nodeB, string $position = 'after'): void
    {
        $rs = $this->getChildren(0, $nodeA);
        if ($rs->isEmpty()) {
            throw new BadRequestException('Node does not exist.');
        }

        $A_left  = $rs->intField($this->f_left);
        $A_right = $rs->intField($this->f_right);
        $A_level = $rs->intField('level');

        $rs = $this->getChildren(0, $nodeB);
        if ($rs->isEmpty()) {
            throw new BadRequestException('Node does not exist.');
        }

        $B_left  = $rs->intField($this->f_left);
        $B_right = $rs->intField($this->f_right);
        $B_level = $rs->intField('level');

        if ($A_level !== $B_level) {
            throw new ProcessException('Cannot change position');
        }

        $rs      = $this->getParents($nodeA);
        $parentA = $rs->isEmpty() ? 0 : $rs->intField($this->f_id);
        $rs      = $this->getParents($nodeB);
        $parentB = $rs->isEmpty() ? 0 : $rs->intField($this->f_id);

        if ($parentA !== $parentB) {
            throw new ProcessException('Cannot change position');
        }

        $sql = new UpdateStatement();
        $sql->reference($this->table);

        $A_size = $A_right - $A_left + 1;

        if ($position === 'before') {
            if ($A_left > $B_left) {
                $sql
                    ->setExpression(
                        $this->f_right,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)      => $sql->minus($this->f_right, $A_left - $B_left),
                                $sql->betweenExpression($this->f_left, (string) $B_left, (string) ($A_left - 1)) => $sql->plus($this->f_right, $A_size),
                            ],
                            $this->f_right
                        )
                    )
                    ->setExpression(
                        $this->f_left,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)      => $sql->minus($this->f_left, $A_left - $B_left),
                                $sql->betweenExpression($this->f_left, (string) $B_left, (string) ($A_left - 1)) => $sql->plus($this->f_left, $A_size),
                            ],
                            $this->f_left
                        )
                    )
                    ->where($sql->betweenExpression($this->f_left, (string) $B_left, (string) $A_right));
            } else {
                $shift = ($B_left - $A_left) - $A_size;

                $sql
                    ->setExpression(
                        $this->f_right,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)             => $sql->plus($this->f_right, $shift),
                                $sql->betweenExpression($this->f_left, (string) ($A_right + 1), (string) ($B_left - 1)) => $sql->minus($this->f_right, $A_size),
                            ],
                            $this->f_right
                        )
                    )
                    ->setExpression(
                        $this->f_left,
                        $sql->caseWhen(
                            [
                                $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)             => $sql->plus($this->f_left, $shift),
                                $sql->betweenExpression($this->f_left, (string) ($A_right + 1), (string) ($B_left - 1)) => $sql->minus($this->f_left, $A_size),
                            ],
                            $this->f_left
                        )
                    )
                    ->where($sql->betweenExpression($this->f_left, (string) $A_left, (string) ($B_left - 1)));
            }
        } elseif ($A_left > $B_left) {
            $shift = $A_left - $B_left - ($B_right - $B_left + 1);

            $sql
                ->setExpression(
                    $this->f_right,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)             => $sql->minus($this->f_right, $shift),
                            $sql->betweenExpression($this->f_left, (string) ($B_right + 1), (string) ($A_left - 1)) => $sql->plus($this->f_right, $A_size),
                        ],
                        $this->f_right
                    )
                )
                ->setExpression(
                    $this->f_left,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)             => $sql->minus($this->f_left, $shift),
                            $sql->betweenExpression($this->f_left, (string) ($B_right + 1), (string) ($A_left - 1)) => $sql->plus($this->f_left, $A_size),
                        ],
                        $this->f_left
                    )
                )
                ->where($sql->betweenExpression($this->f_left, (string) ($B_right + 1), (string) $A_right));
        } else {
            $shift = $B_right - $A_right;

            $sql
                ->setExpression(
                    $this->f_left,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_left, (string) $A_left, (string) $A_right)        => $sql->plus($this->f_left, $shift),
                            $sql->betweenExpression($this->f_left, (string) ($A_right + 1), (string) $B_right) => $sql->minus($this->f_left, $A_size),
                        ],
                        $this->f_left
                    )
                )
                ->setExpression(
                    $this->f_right,
                    $sql->caseWhen(
                        [
                            $sql->betweenExpression($this->f_right, (string) $A_left, (string) $A_right)        => $sql->plus($this->f_right, $shift),
                            $sql->betweenExpression($this->f_right, (string) ($A_right + 1), (string) $B_right) => $sql->minus($this->f_right, $A_size),
                        ],
                        $this->f_right
                    )
                )
                ->where($sql->betweenExpression($this->f_left, (string) $A_left, (string) $B_right));
        }

        $sql
            ->where(trim($this->getCondition('', '')))
        ->update();
    }

    /**
     * Get the condition.
     *
     * @param   string  $start      The start
     * @param   string  $prefix     The prefix
     *
     * @return  string  The condition.
     */
    protected function getCondition(string $start = 'AND', string $prefix = ''): string
    {
        return ' ' . $start . ' ' . $prefix . 'blog_id = ' . (new SqlStatement())->quote($this->blog_id) . ' ';
    }

    /**
     * Get fields.
     *
     * @param   array<array-key,string>     $fields     The start
     * @param   string                      $prefix     The prefix
     *
     * @return  string  The fields
     */
    protected function getFields(array $fields = [], string $prefix = ''): string
    {
        return ', ' . $prefix . implode(', ' . $prefix, ['cat_title', 'cat_url', 'cat_desc', ...$fields]);
    }
}
