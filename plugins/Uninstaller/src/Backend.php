<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Plugin\Uninstaller;

use Dotclear\App;
use Dotclear\Helper\Process\TraitProcess;
use Dotclear\Core\Backend\ModulesList;
use Dotclear\Module\ModuleDefine;
use Exception;

/**
 * @brief   The module backend process.
 * @ingroup Uninstaller
 */
class Backend
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::BACKEND));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        App::behavior()->addBehaviors([
            // add "uninstall" button to modules list
            'adminModulesListGetActionsV2' => function (ModulesList $list, ModuleDefine $define): string {
                // Get module type
                $type = $define->get('type');
                if (!is_string($type) || $type === '') {
                    return '';
                }

                // do not uninstall current theme
                if (
                    $type               === 'theme'
                    && $define->getId() === App::blog()->settings()->get('system')->getStr('theme', false)
                ) {
                    return '';
                }

                // do not uninstall distributed plugins
                $distributed = is_bool($distributed = $define->get('distributed')) && $distributed;
                if ($type === 'plugin' && $distributed) {
                    return '';
                }

                return count(Uninstaller::instance()->loadModules([$define])->getUserActions($define->getId())) === 0 ? '' :
                    sprintf(
                        ' <a href="%s" class="button delete uninstall_module_button">' . __('Uninstall') . '</a>',
                        My::manageUrl(['type' => $type, 'id' => $define->getId()])
                    );
            },

            // perform direct action on theme deletion
            'themeBeforeDeleteV2' => function (ModuleDefine $define): string {
                self::moduleBeforeDelete($define);

                return '';
            },

            // perform direct action on plugin deletion
            'pluginBeforeDeleteV2' => function (ModuleDefine $define): string {
                self::moduleBeforeDelete($define);

                return '';
            },

            // add js to hide delete button when uninstaller exists
            'pluginsToolsHeadersV2' => self::modulesToolsHeader(...),

            // add js to hide delete button when uninstaller exists
            'themesToolsHeadersV2' => self::modulesToolsHeader(...),
        ]);

        return true;
    }

    /**
     * Perfom direct action on module deletion.
     *
     * This does not perform action on disabled module.
     *
     * @param   ModuleDefine    $define     The module
     */
    protected static function moduleBeforeDelete(ModuleDefine $define): void
    {
        if (My::settings()->getBool('no_direct_uninstall', false)) {
            return;
        }

        try {
            $uninstaller = Uninstaller::instance()->loadModules([$define]);

            // Do not perform direct actions on module if a duplicate exists.
            if (
                !in_array($define->get('type'), ['plugin', 'theme'], true)
                || $define->get('type') === 'plugin' && 1 < count(App::plugins()->getDefines(['id' => $define->getId()]))
                || $define->get('type') === 'theme'  && 1 < count(App::themes()->getDefines(['id' => $define->getId()]))
            ) {
                return;
            }

            $done = [];
            foreach ($uninstaller->getDirectActions($define->getId()) as $cleaner => $stack) {
                foreach ($stack as $action) {
                    if (!$action instanceof ActionDescriptor) {
                        continue;
                    }

                    if ($uninstaller->execute($cleaner, $action->id, $action->ns)) {
                        $done[] = $action->success;
                    } else {
                        App::error()->add($action->error);
                    }
                }
            }

            // If direct actions are made, do not execute dotclear delete action.
            if ($done !== []) {
                array_unshift($done, __('Plugin has been successfully uninstalled.'));
                App::backend()->notices()->addSuccessNotice(implode('<br>', $done));
                if ($define->get('type') === 'theme') {
                    App::backend()->url()->redirect(name: 'admin.blog.theme', suffix: '#themes');
                } else {
                    App::backend()->url()->redirect(name: 'admin.plugins', suffix: '#plugins');
                }
            }
        } catch (Exception $exception) {
            App::error()->add($exception->getMessage());
        }
    }

    /**
     * Get backend URL of uninstaller js.
     *
     * @return  string  The URL
     */
    protected static function modulesToolsHeader(): string
    {
        return My::jsLoad('backend');
    }
}
