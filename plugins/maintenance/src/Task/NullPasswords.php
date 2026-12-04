<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\maintenance\Task;

use Dotclear\App;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Plugin\maintenance\MaintenanceTask;

/**
 * @brief   Verify null passwords in posts maintenance task.
 * @ingroup maintenance
 */
class NullPasswords extends MaintenanceTask
{
    /**
     * Task ID (class name).
     */
    protected ?string $id = 'dcMaintenanceNullPasswords';

    /**
     * Task group container.
     */
    protected string $group = 'index';

    /**
     * Initialize task object.
     */
    protected function init(): void
    {
        $this->task    = __('Verify empty passwords in entries');
        $this->success = __('Empty passwords in entries have been verified.');
        $this->error   = __('Failed to verify empty passwords in entries.');

        $this->description = __('Verify that empty passwords are stored in correct format. This operation can be useful when importing from another blog platform (or when migrating from Dotclear 1 to Dotclear 2, or from an older version of Dotclear).');
    }

    public function execute(): bool|int
    {
        $this->verifyAllPasswords();

        return true;
    }

    /**
     * Reinits empty string paddwords to NULL in post table.
     */
    public function verifyAllPasswords(): void
    {
        $sql = new UpdateStatement();
        $sql
            ->from(App::db()->con()->prefix() . App::blog()::POST_TABLE_NAME)
            ->where('post_password = ' . $sql->quote(''))
            ->setExpression('post_password', 'NULL')
        ->update();
    }
}
