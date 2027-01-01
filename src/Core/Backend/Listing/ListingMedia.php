<?php

/**
 * @package     Dotclear
 * @subpackage  Backend
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core\Backend\Listing;

use ArrayObject;
use Dotclear\App;
use Dotclear\Core\Backend\Filter\FilterMedia;
use Dotclear\Core\Backend\MediaPage;
use Dotclear\Helper\Date;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\File\MediaFile;
use Dotclear\Helper\Html\Form\Caption;
use Dotclear\Helper\Html\Form\Checkbox;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Img;
use Dotclear\Helper\Html\Form\Li;
use Dotclear\Helper\Html\Form\Link;
use Dotclear\Helper\Html\Form\None;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Set;
use Dotclear\Helper\Html\Form\Single;
use Dotclear\Helper\Html\Form\Strong;
use Dotclear\Helper\Html\Form\Table;
use Dotclear\Helper\Html\Form\Td;
use Dotclear\Helper\Html\Form\Text;
use Dotclear\Helper\Html\Form\Th;
use Dotclear\Helper\Html\Form\Timestamp;
use Dotclear\Helper\Html\Form\Tr;
use Dotclear\Helper\Html\Form\Ul;
use Dotclear\Helper\Html\Html;

/**
 * @brief   Media list pager form helper.
 *
 * @since   2.20
 */
class ListingMedia extends Listing
{
    /**
     * Display a media list.
     *
     * @param   MediaPage       $filters        The filters
     * @param   string          $enclose_block  The enclose block
     * @param   bool            $query          The query
     * @param   string          $page_adminurl  The page adminurl
     */
    public function display(MediaPage $filters, string $enclose_block = '', bool $query = false, string $page_adminurl = 'admin.media'): void
    {
        $nb_items   = $this->rs_count - (!empty($filters->d) ? 1 : 0);
        $nb_folders = !empty($filters->d) ? -1 : 0;

        if (!empty($filters->q) && !$query) {
            echo (new Para())
                ->class('warn')
                ->items([
                    (new Strong(__('No file matches the filter'))),
                ])
            ->render();
        } elseif ($nb_items < 1) {
            echo (new Para())
                ->class('info')
                ->items([
                    (new Strong(__('No file.'))),
                ])
            ->render();
        }

        $page = is_numeric($page = $filters->page) ? (int) $page : 0;
        $nb   = is_numeric($nb = $filters->nb) ? (int) $nb : 0;

        $pager = new Pager($page, $this->rs_count, $nb, 10);
        $d     = $filters->currentDir();
        if (!empty($d)) {
            $pager->setArgs([
                'd' => $d,
            ]);
        }

        $items = $this->rs->rows();
        foreach ($items as $item) {
            if (is_array($item)) {  // @phpstan-ignore function.alreadyNarrowedType
                // Convert array to object->properties (will then pretend to be like a MediaFile object)
                $item = (object) $item;
            }

            if ((bool) $item->d) {
                $nb_folders++;
            }
        }

        $nb_files = $nb_items - $nb_folders;

        if ($filters->show() && $query) {
            $caption = sprintf(__('One file matches the filter.', '%d files match the filter.', $nb_items), $nb_items);
        } else {
            $caption = ($nb_files > 0 && $nb_folders > 0 ?
                sprintf(__('Nb of items: %1$d → %2$d folder(s) + %3$d file(s)'), $nb_items, $nb_folders, $nb_files) :
                sprintf(__('Nb of items: %d'), $nb_items));
        }

        $dirs  = [];
        $files = [];
        for ($index = $pager->index_start, $index_in_page = 0; $index <= $pager->index_end; $index++, $index_in_page++) {
            $item = $items[$index];
            if (is_array($item)) {  // @phpstan-ignore function.alreadyNarrowedType
                // Convert array to object->properties (will then pretend to be like a MediaFile object)
                $item = (object) $item;
            }

            if ((bool) $item->d) {
                // @phpstan-ignore argument.type
                $dirs[] = self::mediaItem($filters, $items[$index], $index_in_page, $query, $page_adminurl);
            } else {
                // @phpstan-ignore argument.type
                $files[] = self::mediaItem($filters, $items[$index], $index_in_page, $query, $page_adminurl);
            }
        }

        if ($filters->file_mode === FilterMedia::MODE_LIST) {
            $buffer = (new Div())
                ->class('table-outer')
                ->items([
                    (new Table())
                        ->class('media-item-bloc')
                        ->caption(new Caption($caption))
                        ->items([
                            (new Tr())
                                ->items([
                                    (new Th())
                                        ->colspan(2)
                                        ->class('first')
                                        ->text(__('Name')),
                                    (new Th())
                                        ->scope('col')
                                        ->text(__('Date')),
                                    (new Th())
                                        ->scope('col')
                                        ->text(__('Size')),
                                ]),
                            ...$dirs,
                            ...$files,
                        ]),
                ])
            ->render();
        } else {
            $buffer_files = (new Div())
                ->class('media-items-bloc')
                ->items($files)
            ->render();
            if ($enclose_block !== '') {
                $buffer_files = sprintf($enclose_block, $buffer_files, '');
            }

            $buffer = (new Set())
                ->items([
                    $dirs === [] ?
                        (new None()) :
                        (new Div())
                            ->class('folders-group')
                            ->items($dirs),
                    (new Text(null, $buffer_files)),
                    (new Div())
                        ->class('media-stats')
                        ->items([
                            (new Note())
                                ->class('form-stats')
                                ->text($caption),
                        ]),
                ])
            ->render();
        }

        echo $pager->getLinks() . $buffer . $pager->getLinks();
    }

    /**
     * Display a media item.
     *
     * @param   FilterMedia                     $filters        The filters
     * @param   MediaFile|array<string, mixed>  $file           The media file
     * @param   int                             $index          Current index in page
     * @param   bool                            $query          The query
     * @param   string                          $page_adminurl  The page adminurl
     */
    private static function mediaItem(
        FilterMedia $filters,
        MediaFile|array $file,
        int $index,
        bool $query = false,
        string $page_adminurl = 'admin.media'
    ): Tr|Div {
        if (is_array($file)) {
            // Convert array to object->properties (will then pretend to be like a MediaFile object)
            $file = (object) $file;
        }

        $mode = $filters->file_mode === FilterMedia::MODE_LIST ? FilterMedia::MODE_LIST : FilterMedia::MODE_GRID;

        $user_tz = is_string($user_tz = App::auth()->getInfo('user_tz')) ? $user_tz : 'UTC';

        $display_name = is_string($display_name = $file->basename) ? $display_name : '';
        $media_icon   = is_string($media_icon = $file->media_icon) ? $media_icon : '';
        $relname      = is_string($relname = $file->relname) ? $relname : '';
        $file_type    = is_string($file_type = $file->type) ? $file_type : '';
        $file_url     = is_string($file_url = $file->file_url) ? $file_url : '';
        $file_size    = is_numeric($file_size = $file->size) ? (int) $file_size : 0;

        $media_dtstr = !(bool) $file->d && is_string($media_dtstr = $file->media_dtstr) ? $media_dtstr : '';

        $filename = $query ? $relname : $file->basename;
        $filename = is_string($filename) ? $filename : '';

        $classes   = [];
        $classes[] = 'media-item-bloc'; // cope with js message for grid AND list
        if ($mode === FilterMedia::MODE_GRID) {
            $classes[] = 'media-item media-col-' . ($index % 2);
        }

        if ((bool) $file->d) {
            // Folder
            $params = [
                ...$filters->values(),
            ];
            if (isset($params['page'])) {
                $params['page'] = 1;
            }

            $link = App::backend()->url()->get(
                'admin.media',
                [
                    ...$params,
                    'd' => Html::sanitizeURL($relname),
                ]
            );

            if ((bool) $file->parent) {
                $display_name = '..';
                $classes[]    = 'media-folder-up';
            } else {
                $classes[] = 'media-folder';
            }

            $media_icon_mode = 'crop';
        } else {
            // Item
            $params = new ArrayObject([...$filters->values(), 'id' => $file->media_id]);
            unset($params['process']); // move to media item

            # --BEHAVIOR-- adminMediaURLParams -- ArrayObject
            App::behavior()->callBehavior('adminMediaURLParams', $params);

            $params = $params->getArrayCopy();

            $link = App::backend()->url()->get(
                'admin.media.item',
                [
                    ...$params,
                ]
            );

            if ((bool) $file->media_priv) {
                $classes[] = 'media-private';
            }

            $media_icon_mode = is_string($media_icon_mode = $file->media_icon_mode) ? $media_icon_mode : 'crop';
        }

        $icon_class = $media_icon_mode === 'crop' ? 'media-icon-square' : 'media-icon';

        $maxchars = 34; // cope with design
        if (strlen($display_name) > $maxchars) {
            $display_name = substr($display_name, 0, $maxchars - 4) . '...' . ((bool) $file->d ? '' : Files::getExtension($display_name));
        }

        $actions = [];
        if (!(bool) $file->d) {
            if ($filters->select > 0) {
                if ($filters->select === 1) {
                    // Single media selection button
                    $actions[] = (new Link())
                        ->class('insert-media')
                        ->href($link)
                        ->title(__('Select this file'))
                        ->items([
                            (new Img('images/plus.svg'))
                                ->alt(__('Select this file')),
                        ]);
                } else {
                    // Multiple media selection checkbox
                    $actions[] = (new Checkbox(['medias[]', 'media_' . rawurlencode($filename)]))
                        ->value($filename);
                }
            } else {
                // Item
                $post_id = $filters->post_id !== null && is_numeric($post_id = $filters->post_id) ? (int) $post_id : 0;
                if ($post_id !== 0) {
                    // Media attachment button
                    $link_attach = App::backend()->url()->get(
                        'admin.post.media',
                        [
                            'media_id'  => $file->media_id,
                            'post_id'   => $post_id,
                            'attach'    => 1,
                            'link_type' => $filters->link_type,
                        ]
                    );
                    $actions[] = (new Link())
                        ->class('attach-media')
                        ->href($link_attach)
                        ->title(__('Attach this file to entry'))
                        ->items([
                            (new Img('images/plus.svg'))
                                ->alt(__('Attach this file to entry')),
                        ]);
                }

                if ((bool) $filters->popup) {
                    // Media insertion button
                    $actions[] = (new Link())
                        ->class('insert-media-media')
                        ->href($link)
                        ->title(__('Insert this file into entry'))
                        ->items([
                            (new Img('images/plus.svg'))
                                ->alt(__('Insert this file into entry')),
                        ]);
                }
            }
        }

        if ((bool) $file->del) {
            // Deletion button or checkbox
            if (!(bool) $filters->popup && empty($file->d)) {
                if ($filters->select < 2) {
                    // Already set for multiple media selection
                    $actions[] = (new Checkbox(['medias[]', 'media_' . rawurlencode($filename)]))
                        ->value($filename);
                }
            } else {
                $link_remove = App::backend()->url()->get(
                    $page_adminurl,
                    [
                        ...$filters->values(),
                        'remove' => rawurlencode($filename),
                    ]
                );
                $actions[] = (new Link())
                    ->class('media-remove')
                    ->href($link_remove)
                    ->title(__('Delete'))
                    ->items([
                        (new Img('images/trash.svg'))
                            ->alt(__('Delete')),
                    ]);
            }
        }

        $file_types = explode('/', $file_type);
        $class_open = 'modal-' . $file_types[0];

        if ($mode === FilterMedia::MODE_LIST) {
            return (new Tr())
                ->class($classes)
                ->items([
                    (new Td())
                        ->class('media-action')
                        ->items($actions),
                    (new Td())
                        ->class('maximal')
                        ->items([
                            (new Link())
                                ->class(['media-flag', 'media-link'])
                                ->href(rawurldecode($link))
                                ->items([
                                    (new Img($media_icon))
                                        ->class('media-icon-square')
                                        ->alt(''),
                                    (new Text(null, $query ? $filename : $display_name)),
                                ]),
                            (new Single('br')),
                            (new Set())
                                ->items([
                                    (bool) $file->d ?
                                        (new None()) :
                                        (new Set())
                                            ->items([
                                                (bool) $file->media_priv ?
                                                    (new Img('images/locker.svg'))
                                                        ->class(['media-private', 'mark', 'mark-locked'])
                                                        ->alt(__('private media')) :
                                                    (new None()),
                                                (new Text(null, App::media()->getMediaTitle($file))),
                                            ]),
                                ]),
                        ]),
                    (new Td())
                        ->class(['nowrap', 'count'])
                        ->items([
                            (bool) $file->d ?
                                (new None()) :
                                (new Timestamp($media_dtstr))
                                    ->datetime(Date::iso8601((int) strtotime($media_dtstr), $user_tz)),
                        ]),
                    (new Td())
                        ->class(['nowrap', 'count'])
                        ->items([
                            (bool) $file->d ?
                                (new None()) :
                                (new Set())
                                    ->separator(' - ')
                                    ->items([
                                        (new Text(null, Files::size($file_size))),
                                        (new Link())
                                            ->class($class_open)
                                            ->href($file_url)
                                            ->text(__('open')),
                                    ]),
                        ]),
                ]);
        }

        $list = [];
        if (!(bool) $file->d) {
            $list[] = (new Li())
                ->items([
                    (bool) $file->media_priv ?
                        (new Img('images/locker.svg'))
                            ->class(['media-private', 'mark', 'mark-locked'])
                            ->alt(__('private media')) :
                        (new None()),
                    (new Text(null, App::media()->getMediaTitle($file))),
                ]);
            $list[] = (new Li())
                ->separator(' - ')
                ->items([
                    (new Timestamp($media_dtstr))
                        ->datetime(Date::iso8601((int) strtotime($media_dtstr), $user_tz)),
                    (new Text(null, Files::size($file_size))),
                    (new Link())
                        ->class($class_open)
                        ->href($file_url)
                        ->text(__('open')),
                ]);
        }

        if ($actions !== []) {
            $list[] = (new Li())
                ->class('media-action')
                ->items($actions);
        }

        // Show player if relevant
        if ($file_types[0] === 'audio') {
            $list[] = (new Li())
                ->text(App::media()::audioPlayer($file_type, $file_url, null, null, false, false));
        }

        return (new Div())
            ->class($classes)
            ->items([
                (new Para())
                    ->items([
                        (new Link())
                            ->class(['media-icon', 'media-link'])
                            ->href(rawurldecode($link))
                            ->items([
                                (new Img($media_icon))
                                    ->class($icon_class)
                                    ->alt(''),
                                (new Text(null, $query ? $filename : $display_name)),
                            ]),
                    ]),
                count($list) > 0 ?
                    (new Ul())
                        ->items($list) :
                    (new None()),
            ]);
    }

    /**
     * Display a media item.
     *
     * @param   FilterMedia                     $filters        The filters
     * @param   MediaFile|array<string, mixed>  $file           The media file
     * @param   int                             $index          Current index in page
     * @param   bool                            $query          The query
     * @param   string                          $page_adminurl  The page adminurl
     */
    public static function mediaLine(FilterMedia $filters, MediaFile|array $file, int $index, bool $query = false, string $page_adminurl = 'admin.media'): string
    {
        return self::mediaItem($filters, $file, $index, $query, $page_adminurl)->render();
    }
}
