<?php

/**
 * @package     Dotclear
 * @subpackage  Backend
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Core\Backend\Action;

use ArrayObject;
use Dotclear\App;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Form;
use Dotclear\Helper\Html\Form\Hidden;
use Dotclear\Helper\Html\Form\Input;
use Dotclear\Helper\Html\Form\Label;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Select;
use Dotclear\Helper\Html\Form\Submit;
use Dotclear\Helper\Html\Html;
use Dotclear\Schema\Extension\User;
use Exception;

/**
 * @brief   Handler for default actions on posts.
 */
class ActionsPostsDefault
{
    /**
     * Set posts actions.
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     */
    public static function adminPostsActionsPage(ActionsPosts $ap): void
    {
        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_PUBLISH,
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('Status') => App::status()->post()->action()],
                self::doChangePostStatus(...)
            );
        }

        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_PUBLISH,
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('First publication') => [
                    __('Never published')   => 'never',
                    __('Already published') => 'already',
                ]],
                self::doChangePostFirstPub(...)
            );
        }

        $ap->addAction(
            [__('Mark') => [
                __('Mark as selected')   => 'selected',
                __('Mark as unselected') => 'unselected',
            ]],
            self::doUpdateSelectedPost(...)
        );
        $ap->addAction(
            [__('Change') => [
                __('Change category') => 'category',
            ]],
            self::doChangePostCategory(...)
        );
        $ap->addAction(
            [__('Change') => [
                __('Change language') => 'lang',
            ]],
            self::doChangePostLang(...)
        );

        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('Change') => [
                    __('Change author') => 'author',
                ]],
                self::doChangePostAuthor(...)
            );
        }

        $ap->addAction(
            [__('Convert') => [
                __('Convert to HTML') => 'tohtml',
            ]],
            self::doConvertToHtmlPost(...)
        );

        if (App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_DELETE,
            App::auth()::PERMISSION_CONTENT_ADMIN,
        ]), App::blog()->id())) {
            $ap->addAction(
                [__('Delete') => [
                    __('Delete') => 'delete',
                ]],
                self::doDeletePost(...)
            );
        }
    }

    /**
     * Does a change post status.
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     *
     * @throws  Exception
     */
    public static function doChangePostStatus(ActionsPosts $ap): void
    {
        // unknown to published
        $status = App::status()->post()->has((string) $ap->getAction()) ?
            App::status()->post()->level((string) $ap->getAction()) :
            App::status()->post()::PUBLISHED;

        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        // Do not switch to scheduled already published entries
        if ($status === App::status()->post()::SCHEDULED) {
            $rs           = $ap->getRS();
            $excluded_ids = [];
            if ($rs->rows() !== []) {
                while ($rs->fetch()) {
                    if ($rs->intField('post_status') >= App::status()->post()::PUBLISHED) {
                        $excluded_ids[] = $rs->intField('post_id');
                    }
                }
            }

            if ($excluded_ids !== []) {
                $ids = array_diff($ids, $excluded_ids);
            }
        }

        if ($ids === []) {
            throw new Exception(__('Published entries cannot be set to scheduled.'));
        }

        // Set status of remaining entries
        App::blog()->updPostsStatus($ids, $status);

        App::backend()->notices()->addSuccessNotice(
            sprintf(
                __(
                    'One entry has been successfully updated to status : "%2$s".',
                    '%1$d entries have been successfully updated to status : "%2$s".',
                    count($ids)
                ),
                count($ids),
                App::status()->post()->name($status)
            )
        );
        $ap->redirect(true);
    }

    /**
     * Does a change post status.
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     *
     * @throws  Exception
     */
    public static function doChangePostFirstPub(ActionsPosts $ap): void
    {
        $status = match ($ap->getAction()) {
            'never'   => 0,
            'already' => 1,
            default   => null,
        };

        if (!is_null($status)) {
            $ids = $ap->getIDs();
            if ($ids === []) {
                throw new Exception(__('No entry selected.'));
            }

            // Set first publication flag of entries
            App::blog()->updPostsFirstPub($ids, $status);

            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully updated as: "%2$s".',
                        '%1$d entries have been successfully updated as: "%2$s".',
                        count($ids)
                    ),
                    count($ids),
                    $status !== 0 ? __('Already published') : __('Never published')
                )
            );
        }

        $ap->redirect(true);
    }

    /**
     * Does an update selected post.
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     *
     * @throws  Exception
     */
    public static function doUpdateSelectedPost(ActionsPosts $ap): void
    {
        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        $action = $ap->getAction();
        App::blog()->updPostsSelected($ids, $action === 'selected');
        if ($action === 'selected') {
            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully marked as selected.',
                        '%d entries have been successfully marked as selected.',
                        count($ids)
                    ),
                    count($ids)
                )
            );
        } else {
            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully marked as unselected.',
                        '%d entries have been successfully marked as unselected.',
                        count($ids)
                    ),
                    count($ids)
                )
            );
        }

        $ap->redirect(true);
    }

    /**
     * Does a delete post.
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     *
     * @throws  Exception
     */
    public static function doDeletePost(ActionsPosts $ap): void
    {
        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        // Backward compatibility
        foreach ($ids as $id) {
            # --BEHAVIOR-- adminBeforePostDelete -- int
            App::behavior()->callBehavior('adminBeforePostDelete', (int) $id);
        }

        # --BEHAVIOR-- adminBeforePostsDelete -- array<int,string>
        App::behavior()->callBehavior('adminBeforePostsDelete', $ids);

        App::blog()->delPosts($ids);
        App::backend()->notices()->addSuccessNotice(
            sprintf(
                __(
                    'One entry has been successfully deleted.',
                    '%d entries have been successfully deleted.',
                    count($ids)
                ),
                count($ids)
            )
        );

        $ap->redirect(false);
    }

    /**
     * Does a conversion from non-HTML to HTML
     *
     * @param   ActionsPosts    $ap     The ActionsPosts instance
     *
     * @throws  Exception
     */
    public static function doConvertToHtmlPost(ActionsPosts $ap): void
    {
        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        # --BEHAVIOR-- adminBeforePostsDelete -- array<int,string>
        App::behavior()->callBehavior('adminBeforePostsConvertToHtml', $ids);

        App::blog()->convertPostsToHtml($ids);
        App::backend()->notices()->addSuccessNotice(
            sprintf(
                __(
                    'One entry has been successfully converted to HTML.',
                    '%d entries have been successfully converted to HTML.',
                    count($ids)
                ),
                count($ids)
            )
        );

        $ap->redirect(false);
    }

    /**
     * Does a change post category.
     *
     * @param   ActionsPosts                $ap     The ActionsPosts instance
     * @param   ArrayObject<string, mixed>  $post   The parameters ($_POST)
     *
     * @throws  Exception   If no entry selected
     */
    public static function doChangePostCategory(ActionsPosts $ap, ArrayObject $post): void
    {
        if (isset($post['new_cat_id'])) {
            $ids = $ap->getIDs();
            if ($ids === []) {
                throw new Exception(__('No entry selected.'));
            }

            $new_cat_id = is_numeric($new_cat_id = $post['new_cat_id']) ? (int) $new_cat_id : 0;

            if (!empty($post['new_cat_title']) && is_string($post['new_cat_title']) && App::auth()->check(App::auth()->makePermissions([
                App::auth()::PERMISSION_CATEGORIES,
            ]), App::blog()->id())) {
                $cur = App::blog()->categories()->openCategoryCursor();
                $cur->setStrField('cat_title', $post['new_cat_title']);
                $cur->setStrField('cat_url', '');

                $parent_cat = empty($post['new_cat_parent']) ? '' : $post['new_cat_parent'];
                $parent_cat = isset($post['new_cat_parent']) && is_numeric($parent_cat = $post['new_cat_parent']) ? (int) $parent_cat : 0;

                # --BEHAVIOR-- adminBeforeCategoryCreate -- Cursor
                App::behavior()->callBehavior('adminBeforeCategoryCreate', $cur);

                $new_cat_id = App::blog()->addCategory($cur, $parent_cat);

                # --BEHAVIOR-- adminAfterCategoryCreate -- Cursor, string
                App::behavior()->callBehavior('adminAfterCategoryCreate', $cur, $new_cat_id);
            }

            App::blog()->updPostsCategory($ids, $new_cat_id);
            $title = __('(No cat)');
            if ($new_cat_id !== 0) {
                $title = App::blog()->getCategory($new_cat_id)->strField('cat_title');
            }

            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully moved to category "%2$s".',
                        '%1$d entries have been successfully moved to category "%2$s".',
                        count($ids)
                    ),
                    count($ids),
                    Html::escapeHTML($title)
                )
            );

            $ap->redirect(true);
        } else {
            $ap->beginPage(
                App::backend()->page()->breadcrumb(
                    [
                        Html::escapeHTML(App::blog()->name())    => '',
                        $ap->getCallerTitle()                    => $ap->getRedirection(true),
                        __('Change category for this selection') => '',
                    ]
                )
            );
            # categories list
            # Getting categories
            $categories_combo = App::backend()->combos()->getCategoriesCombo(
                App::blog()->getCategories()
            );

            $items = [
                $ap->checkboxes(),
                (new Para())
                    ->items([
                        (new Label(__('Category:'), Label::OUTSIDE_LABEL_BEFORE))
                            ->for('new_cat_id'),
                        (new Select('new_cat_id'))
                            ->items($categories_combo)
                            ->default(''),
                    ]),
            ];

            if (App::auth()->check(App::auth()->makePermissions([
                App::auth()::PERMISSION_CATEGORIES,
            ]), App::blog()->id())) {
                $items[] = (new Div())
                    ->items([
                        (new Note())
                            ->text(__('Create a new category for the post(s)'))
                            ->id('new_cat'),
                        (new Para())
                            ->items([
                                (new Label(__('Title:'), Label::OUTSIDE_LABEL_BEFORE))
                                    ->for('new_cat_title'),
                                (new Input('new_cat_title'))
                                    ->size(30)
                                    ->maxlength(255)
                                    ->value(''),
                            ]),
                        (new Para())
                            ->items([
                                (new Label(__('Parent:'), Label::OUTSIDE_LABEL_BEFORE))
                                    ->for('new_cat_parent'),
                                (new Select('new_cat_parent'))
                                    ->items($categories_combo)
                                    ->default(''),
                            ]),
                    ]);
            }

            $items[] = (new Para())
                ->items([
                    App::nonce()->formNonce(),
                    ...$ap->hiddenFields(),
                    (new Hidden('action', 'category')),
                    (new Submit('save'))
                        ->value(__('Save')),
                ]);

            echo (new Form('dochangepostcategory'))
                ->method('post')
                ->action($ap->getURI())
                ->fields($items)
                ->render();

            $ap->endPage();
        }
    }

    /**
     * Does a change post author.
     *
     * @param   ActionsPosts                    $ap     The ActionsPosts instance
     * @param   ArrayObject<string, mixed>      $post   The parameters ($_POST)
     *
     * @throws  Exception   If no entry selected
     */
    public static function doChangePostAuthor(ActionsPosts $ap, ArrayObject $post): void
    {
        if (isset($post['new_auth_id']) && App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_ADMIN,
        ]), App::blog()->id())) {
            $new_user_id = isset($post['new_auth_id']) && is_string($new_user_id = $post['new_auth_id']) ? $new_user_id : '';
            if ($new_user_id === '') {
                throw new Exception(__('New user not selected.'));
            }

            $ids = $ap->getIDs();
            if ($ids === []) {
                throw new Exception(__('No entry selected.'));
            }

            if (App::users()->getUser($new_user_id)->isEmpty()) {
                throw new Exception(__('This user does not exist.'));
            }

            $cur = App::blog()->openPostCursor();
            $cur->setStrField('user_id', $new_user_id);

            $sql = new UpdateStatement();
            $sql
                ->where('post_id ' . $sql->in($ids))
                ->update($cur);

            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully set to user "%2$s".',
                        '%1$d entries have been successfully set to user "%2$s".',
                        count($ids)
                    ),
                    count($ids),
                    Html::escapeHTML($new_user_id)
                )
            );

            $ap->redirect(true);
        } else {
            $usersList = [];
            if (App::auth()->check(App::auth()->makePermissions([
                App::auth()::PERMISSION_ADMIN,
            ]), App::blog()->id())) {
                $params = [
                    'limit' => 100,
                    'order' => 'nb_post DESC',
                ];
                $rs       = App::users()->getUsers($params);
                $rsStatic = $rs->toStatic();
                $rsStatic->extend(User::class);
                $rsStatic = $rsStatic->toStatic();
                $rsStatic->lexicalSort('user_id');
                while ($rsStatic->fetch()) {
                    $usersList[] = $rsStatic->strField('user_id');
                }
            }

            $ap->beginPage(
                App::backend()->page()->breadcrumb(
                    [
                        Html::escapeHTML(App::blog()->name())  => '',
                        $ap->getCallerTitle()                  => $ap->getRedirection(true),
                        __('Change author for this selection') => '',
                    ]
                ),
                App::backend()->page()->jsLoad('js/jquery/jquery.autocomplete.js') .
                    App::backend()->page()->jsJson('users_list', $usersList)
            );

            echo (new Form('dochangepostauthor'))
                ->method('post')
                ->action($ap->getURI())
                ->fields([
                    $ap->checkboxes(),
                    (new Para())
                        ->items([
                            (new Label(__('New author (author ID):'), Label::OUTSIDE_LABEL_BEFORE))
                                ->for('new_auth_id'),
                            (new Input('new_auth_id'))
                                ->size(20)
                                ->maxlength(255)
                                ->value(''),
                        ]),
                    (new Para())
                        ->items([
                            App::nonce()->formNonce(),
                            ...$ap->hiddenFields(),
                            (new Hidden('action', 'author')),
                            (new Submit('save'))
                                ->value(__('Save')),

                        ]),
                ])
                ->render();

            $ap->endPage();
        }
    }

    /**
     * Does a change post language.
     *
     * @param   ActionsPosts                    $ap     The ActionsPosts instance
     * @param   ArrayObject<string, mixed>      $post   The parameters ($_POST)
     *
     * @throws  Exception   If no entry selected
     */
    public static function doChangePostLang(ActionsPosts $ap, ArrayObject $post): void
    {
        $ids = $ap->getIDs();
        if ($ids === []) {
            throw new Exception(__('No entry selected.'));
        }

        if (isset($post['new_lang'])) {
            $new_lang = isset($post['new_lang']) && is_string($new_lang = $post['new_lang']) ? $new_lang : '';
            if ($new_lang === '') {
                throw new Exception(__('New language not selected.'));
            }

            $cur = App::blog()->openPostCursor();
            $cur->setStrField('post_lang', $new_lang);

            $sql = new UpdateStatement();
            $sql
                ->where('post_id ' . $sql->in($ids))
                ->update($cur);

            App::backend()->notices()->addSuccessNotice(
                sprintf(
                    __(
                        'One entry has been successfully set to language "%2$s".',
                        '%1$d entries have been successfully set to language "%2$s".',
                        count($ids)
                    ),
                    count($ids),
                    Html::escapeHTML(App::lang()->getLanguageName($new_lang))
                )
            );
            $ap->redirect(true);
        } else {
            $ap->beginPage(
                App::backend()->page()->breadcrumb(
                    [
                        Html::escapeHTML(App::blog()->name())    => '',
                        $ap->getCallerTitle()                    => $ap->getRedirection(true),
                        __('Change language for this selection') => '',
                    ]
                )
            );
            // Prepare languages combo
            $lang_combo = App::backend()->combos()->getLangsCombo(
                App::blog()->getLangs([
                    'order_by' => 'nb_post',
                    'order'    => 'desc',
                ]),
                true,    // Also show never used languages
                true
            );

            echo (new Form('dochangepostlang'))
                ->method('post')
                ->action($ap->getURI())
                ->fields([
                    $ap->checkboxes(),
                    (new Para())
                        ->items([
                            (new Label(__('Entry language:'), Label::OUTSIDE_LABEL_BEFORE))
                                ->for('new_lang'),
                            (new Select('new_lang'))
                                ->items($lang_combo)
                                ->default(''),
                        ]),
                    (new Para())
                        ->items([
                            App::nonce()->formNonce(),
                            ...$ap->hiddenFields(),
                            (new Hidden('action', 'lang')),
                            (new Submit('save'))
                                ->value(__('Save')),

                        ]),
                ])
                ->render();

            $ap->endPage();
        }
    }
}
