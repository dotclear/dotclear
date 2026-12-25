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
use Dotclear\Helper\Html\Form\Checkbox;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Form;
use Dotclear\Helper\Html\Form\Label;
use Dotclear\Helper\Html\Form\Link;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Submit;
use Dotclear\Helper\Html\Form\Text;
use Dotclear\Helper\Process\TraitProcess;
use Dotclear\Module\ModuleDefine;
use Exception;

/**
 * @brief   The module backend manage process.
 * @ingroup Uninstaller
 */
class Manage
{
    use TraitProcess;

    public static function init(): bool
    {
        return self::status(My::checkContext(My::MANAGE));
    }

    public static function process(): bool
    {
        if (!self::status()) {
            return false;
        }

        // no module selected
        $id = is_string($id = $_REQUEST['id']) ? $id : '';
        if ($id === '') {
            self::doRedirect();
        }

        $type      = self::getType();
        $interface = $type === 'theme' ? App::themes() : App::plugins();

        // load Themes if required
        if ($type === 'theme' && App::themes()->isEmpty()) {
            App::themes()->loadModules(App::blog()->themesPath());
        }

        // get selected module
        $define = $interface->getDefine($id, ['state' => ModuleDefine::STATE_ENABLED]);
        if (!$define->isDefined()) {
            App::error()->add(__('Unknown module id to uninstall.'));
            self::doRedirect();
        }

        // load uninstaller for selected module and check if it has action
        $uninstaller = Uninstaller::instance()->loadModules([$define]);
        $actions     = $uninstaller->getUserActions($define->getId());
        if (count($actions) === 0) {
            App::error()->add(__('There are no uninstall actions for this module.'));
            self::doRedirect();
        }

        // nothing to do
        if ($_POST === []) {
            return true;
        }

        try {
            $done = [];
            // loop through module uninstall actions and execute them
            foreach ($actions as $cleaner => $stack) {
                foreach ($stack as $action) {
                    if (!$action instanceof ActionDescriptor) {
                        continue;
                    }

                    if (isset($_POST['action']) && is_array($_POST['action'])) {
                        $post_action = $_POST['action'];
                        if (isset($post_action[$cleaner]) && is_array($post_action[$cleaner])) {
                            $setting_name = $post_action[$cleaner][$action->id] ?? '';
                            if (is_string($setting_name) && $setting_name !== '') {
                                if ($uninstaller->execute($cleaner, $action->id, $setting_name)) {
                                    $done[] = $action->success;
                                } else {
                                    App::error()->add($action->error);
                                }
                            }
                        }
                    }
                }
            }

            // list success actions
            if ($done !== []) {
                array_unshift($done, __('Uninstall action successfuly excecuted.'));
                App::backend()->notices()->addSuccessNotice(implode('<br>', $done));
            } else {
                App::backend()->notices()->addWarningNotice(__('No uninstall action done.'));
            }

            self::doRedirect();
        } catch (Exception $exception) {
            App::error()->add($exception->getMessage());
        }

        return true;
    }

    public static function render(): void
    {
        if (!self::status()) {
            return;
        }

        $id = is_string($id = $_REQUEST['id']) ? $id : '';
        if ($id === '') {
            return;
        }

        $type      = self::getType();
        $interface = $type === 'theme' ? App::themes() : App::plugins();

        // load module uninstaller
        $define      = $interface->getDefine($id, ['state' => ModuleDefine::STATE_ENABLED]);
        $uninstaller = Uninstaller::instance()->loadModules([$define]);
        $fields      = [];

        // custom actions form fields
        if ($uninstaller->hasRender($define->getId())) {
            $fields[] = (new Text(null, $uninstaller->render($define->getId())));
        }

        // user actions form fields
        foreach ($uninstaller->getUserActions($define->getId()) as $cleaner => $stack) {
            foreach ($stack as $action) {
                if (!$action instanceof ActionDescriptor) {
                    continue;
                }

                $fields[] = (new Para())
                    ->items([
                        (new Checkbox(['action[' . $cleaner . '][' . $action->id . ']', 'action_' . $cleaner . '_' . $action->id], $action->default))
                            ->value($action->ns),
                        (new Label($action->query, Label::OUTSIDE_LABEL_AFTER))
                            ->for('action_' . $cleaner . '_' . $action->id)
                            ->class('classic'),
                    ]);
            }
        }

        // submit
        $fields[] = (new Para())
            ->class('form-buttons')
            ->separator(' ')
            ->items([
                (new Submit(['do']))
                    ->value(__('Perform selected actions'))
                    ->class('delete'),
                (new Link())
                    ->class('button')
                    ->text(__('Cancel'))
                    ->href(self::getRedirect()),
                ...My::hiddenFields([
                    'type' => self::getType(),
                    'id'   => $define->getId(),
                ]),
            ]);

        // display form
        App::backend()->page()->openModule(
            My::name(),
            App::backend()->page()->jsJson('uninstaller', ['confirm_uninstall' => __('Are you sure you perform these ations?')]) .
                My::jsLoad('manage') .

                # --BEHAVIOR-- UninstallerHeader
                App::behavior()->callBehavior('UninstallerHeader')
        );

        echo
        App::backend()->page()->breadcrumb([
            __('System') => '',
            My::name()   => '',
        ]) .
            App::backend()->notices()->getNotices();

        $name    = is_string($name = $define->get('name')) ? $name : '???';
        $version = is_string($version = $define->get('version')) ? $version : '???';

        echo (new Div())
            ->items([
                (new Text('h3', sprintf((self::getType() === 'theme' ? __('Uninstall theme "%s"') : __('Uninstall plugin "%s"')), __($name)))),
                (new Note())->text(sprintf(__('The module "%1$s" version %2$s offers advanced uninstall process:'), $define->getId(), $version)),
                (new Form('uninstall-form'))
                    ->method('post')
                    ->action(My::manageUrl())
                    ->fields($fields),
            ])
            ->render();

        App::backend()->page()->closeModule();
    }

    private static function getType(): string
    {
        return ($_REQUEST['type'] ?? 'theme') === 'theme' ? 'theme' : 'plugin';
    }

    private static function getRedir(): string
    {
        return self::getType() === 'theme' ? 'admin.blog.theme' : 'admin.plugins';
    }

    private static function getRedirect(): string
    {
        return App::backend()->url()->get(self::getRedir()) . '#' . self::getType() . 's';
    }

    private static function doRedirect(): void
    {
        App::backend()->url()->redirect(name: self::getRedir(), suffix: '#' . self::getType() . 's');
    }
}
