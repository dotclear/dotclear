<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\widgets;

use Dotclear\Helper\Process\TraitProcess;
use Dotclear\Interface\Core\BlogWorkspaceInterface;

/**
 * @brief   The module install process.
 * @ingroup widgets
 */
class Install
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::INSTALL));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        // Init widgets
        Widgets::init();

        // Sanitize stored widget settings if defined
        $s    = My::settings();
        $list = [
            'widgets_nav',
            'widgets_extra',
            'widgets_custom',
        ];

        foreach ($list as $name) {
            self::sanitize($s, $name);
        }

        return true;
    }

    private static function sanitize(BlogWorkspaceInterface $settings, string $name): void
    {
        $stored = $settings->get($name);
        if ($stored !== null) {
            // Load and save the widgets set
            $settings->put($name, WidgetsStack::load($stored)->store());
        }
    }
}
