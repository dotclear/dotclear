<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\importExport;

use ArrayObject;
use Dotclear\App;
use Dotclear\Database\MetaRecord;
use Dotclear\Database\Statement\DeleteStatement;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Helper\Crypt;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\Html\Form\Checkbox;
use Dotclear\Helper\Html\Form\Div;
use Dotclear\Helper\Html\Form\Fieldset;
use Dotclear\Helper\Html\Form\File;
use Dotclear\Helper\Html\Form\Form;
use Dotclear\Helper\Html\Form\Hidden;
use Dotclear\Helper\Html\Form\Input;
use Dotclear\Helper\Html\Form\Label;
use Dotclear\Helper\Html\Form\Legend;
use Dotclear\Helper\Html\Form\None;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Number;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Form\Password;
use Dotclear\Helper\Html\Form\Radio;
use Dotclear\Helper\Html\Form\Select;
use Dotclear\Helper\Html\Form\Set;
use Dotclear\Helper\Html\Form\Submit;
use Dotclear\Helper\Html\Form\Text;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Network\Http;
use Dotclear\Helper\Text as Txt;
use Dotclear\Interface\Database\ConnectionInterface;
use Dotclear\Plugin\blogroll\Blogroll;
use Exception;

/**
 * @brief   The WP import module handler.
 * @ingroup importExport
 *
 * Content can be read from the WordPress database
 * or from a WordPress export file (WXR, Tools > Export in WordPress).
 * Both sources are read into the same normalized arrays before being written in the blog.
 *
 * @phpstan-type WpUser array{
 *      wp_id: int,
 *      login: string,
 *      email: string,
 *      url: string,
 *      display_name: string,
 *      registered: string,
 *      first_name: string,
 *      last_name: string,
 *      description: string,
 *      rich_editing: ?bool,
 *      role: string
 * }
 * @phpstan-type WpCategory array{
 *      term_id: int,
 *      slug: string,
 *      name: string,
 *      description: string,
 *      parent: string
 * }
 * @phpstan-type WpLink array{
 *      url: string,
 *      name: string,
 *      description: string,
 *      rel: string
 * }
 * @phpstan-type WpComment array{
 *      author: string,
 *      email: string,
 *      url: string,
 *      ip: string,
 *      date: string,
 *      content: string,
 *      approved: string,
 *      type: string
 * }
 * @phpstan-type WpPost array{
 *      wp_id: int,
 *      author: string,
 *      title: string,
 *      date: string,
 *      modified: string,
 *      name: string,
 *      type: string,
 *      status: string,
 *      password: string,
 *      comment_status: string,
 *      ping_status: string,
 *      content: string,
 *      url: string,
 *      categories: list<array{slug: string, name: string}>,
 *      tags: list<string>,
 *      pings: list<string>,
 *      comments: list<WpComment>
 * }
 * @phpstan-type WpVars array{
 *      source: string,
 *      xml_file: string,
 *      xml_unlink: int,
 *      db_host: string,
 *      db_name: string,
 *      db_user: string,
 *      db_pwd: string,
 *      db_prefix: string,
 *      ignore_first_cat: int,
 *      ignored_cat: string,
 *      cat_import: int,
 *      cat_as_tags: int,
 *      cat_tags_prefix: string,
 *      post_limit: int,
 *      post_count: int,
 *      post_formater: string,
 *      comment_formater: string,
 *      user_ids: array<string, string>,
 *      cat_ids: array<string, int>,
 *      permalink_template: string
 * }
 */
class ModuleImportWp extends Module
{
    /**
     * Source: WordPress database.
     */
    public const SOURCE_DB = 'db';

    /**
     * Source: WordPress export file (WXR).
     */
    public const SOURCE_XML = 'xml';

    /**
     * WordPress entries status that are not imported.
     *
     * @var list<string>
     */
    public const SKIPPED_STATUS = ['auto-draft', 'trash', 'inherit'];

    /**
     * WordPress comments types that are imported (others, like block notes, are not).
     *
     * @var list<string>
     */
    public const COMMENT_TYPES = ['', 'comment', 'trackback', 'pingback'];

    protected ConnectionInterface $con;

    protected ?ConnectionInterface $wordpress_db = null;

    protected ?WpXmlReader $wordpress_xml = null;

    protected string $prefix;

    protected string $blog_id;

    protected ?string $action = null;

    protected int $step = 1;

    protected int $post_offset = 0;

    protected int $post_limit = 20;

    /**
     * WordPress categories parents (slug => parent slug), used for permalinks.
     *
     * @var null|array<string, string>  $category_parents
     */
    protected ?array $category_parents = null;

    /**
     * @var array<string, bool>     $has_table
     */
    protected array $has_table = [];

    /**
     * @var WpVars  $vars
     */
    protected array $vars;

    /**
     * @var WpVars  $base_vars
     */
    protected array $base_vars = [
        'source'             => self::SOURCE_XML,
        'xml_file'           => '',
        'xml_unlink'         => 0,
        'db_host'            => '',
        'db_name'            => '',
        'db_user'            => '',
        'db_pwd'             => '',
        'db_prefix'          => 'wp_',
        'ignore_first_cat'   => 1,
        'ignored_cat'        => '',
        'cat_import'         => 1,
        'cat_as_tags'        => 0,
        'cat_tags_prefix'    => 'cat: ',
        'post_limit'         => 20,
        'post_count'         => 0,
        'post_formater'      => 'xhtml',
        'comment_formater'   => 'xhtml',
        'user_ids'           => [],
        'cat_ids'            => [],
        'permalink_template' => '',
    ];

    /**
     * WordPress permalink tags.
     *
     * @var list<string>
     */
    protected array $permalink_tags = [
        '%year%',
        '%monthnum%',
        '%day%',
        '%hour%',
        '%minute%',
        '%second%',
        '%postname%',
        '%post_id%',
        '%category%',
        '%author%',
    ];

    /**
     * @var array<string, array<string, string>|string>    $formaters
     */
    protected array $formaters;

    /**
     * Sets the module information.
     */
    protected function setInfo(): void
    {
        $this->type        = 'import';
        $this->name        = __('WordPress import');
        $this->description = __('Import a WordPress installation or a WordPress export file (XML) into your current blog.');
    }

    public function init(): void
    {
        $this->con     = App::db()->con();
        $this->prefix  = App::db()->con()->prefix();
        $this->blog_id = App::blog()->id();

        $this->readVars();

        if ($this->vars['post_limit'] > 0) {
            $this->post_limit = $this->vars['post_limit'];
        }

        $this->formaters = App::backend()->combos()->getFormatersCombo();
    }

    protected function readVars(): void
    {
        $vars = App::session()->get('wp_import_vars');
        if (is_array($vars)) {
            /**
             * Merge with default values (vars may come from an older version)
             *
             * @var WpVars  $vars
             */
            $vars       = array_merge($this->base_vars, array_intersect_key($vars, $this->base_vars));
            $this->vars = $vars;
        } else {
            $this->resetVars();
        }
    }

    protected function writeVars(): void
    {
        App::session()->set('wp_import_vars', $this->vars);
    }

    public function resetVars(): void
    {
        if (isset($this->vars)) {
            $this->cleanFile();
        }

        $this->vars = $this->base_vars;
        $this->writeVars();
    }

    /**
     * Delete uploaded export file if any.
     */
    protected function cleanFile(): void
    {
        if ($this->vars['xml_unlink'] !== 0 && $this->vars['xml_file'] !== '' && is_file($this->vars['xml_file'])) {
            @unlink($this->vars['xml_file']);
        }

        $this->vars['xml_file']   = '';
        $this->vars['xml_unlink'] = 0;
    }

    public function process(string $do): void
    {
        $this->action = $do;
    }

    /**
     * Processes the import/export with GUI feedback.
     *
     * We handle process in another way to always display something to user
     *
     * @param   string  $do     action
     */
    protected function guiprocess(string $do): void
    {
        switch ($do) {
            case 'step1':
                $post_formater    = is_string($post_formater = $_POST['post_formater'] ?? '') ? $post_formater : '';
                $comment_formater = is_string($comment_formater = $_POST['comment_formater'] ?? '') ? $comment_formater : '';

                $this->vars['source']           = ($_POST['source'] ?? '') === self::SOURCE_DB ? self::SOURCE_DB : self::SOURCE_XML;
                $this->vars['db_host']          = is_string($_POST['db_host'] ?? null) ? $_POST['db_host'] : '';
                $this->vars['db_name']          = is_string($_POST['db_name'] ?? null) ? $_POST['db_name'] : '';
                $this->vars['db_user']          = is_string($_POST['db_user'] ?? null) ? $_POST['db_user'] : '';
                $this->vars['db_pwd']           = is_string($_POST['db_pwd'] ?? null) ? $_POST['db_pwd'] : '';
                $this->vars['db_prefix']        = is_string($_POST['db_prefix'] ?? null) ? $_POST['db_prefix'] : '';
                $this->vars['ignore_first_cat'] = (int) isset($_POST['ignore_first_cat']);
                $this->vars['cat_import']       = (int) isset($_POST['cat_import']);
                $this->vars['cat_as_tags']      = (int) isset($_POST['cat_as_tags']);
                $this->vars['cat_tags_prefix']  = is_string($_POST['cat_tags_prefix'] ?? null) ? $_POST['cat_tags_prefix'] : '';
                $this->vars['post_limit']       = is_numeric($_POST['post_limit'] ?? null) ? (int) $_POST['post_limit'] : 0;
                $this->vars['post_formater']    = isset($this->formaters[$post_formater]) ? $post_formater : 'xhtml';
                $this->vars['comment_formater'] = isset($this->formaters[$comment_formater]) ? $comment_formater : 'xhtml';
                $this->vars['user_ids']         = [];
                $this->vars['cat_ids']          = [];
                $this->vars['ignored_cat']      = '';

                if ($this->vars['post_limit'] > 0) {
                    $this->post_limit = $this->vars['post_limit'];
                }

                if ($this->vars['source'] === self::SOURCE_DB) {
                    $this->cleanFile();
                    $this->db();
                    $this->closeDb();
                } else {
                    $this->setXmlFile();
                    $this->vars['post_count'] = $this->xml()->postCount();
                }

                $this->writeVars();
                $this->step = 2;
                echo $this->progressBar(1);

                break;
            case 'step2':
                $this->step = 2;
                $this->importUsers();
                $this->step = 3;
                echo $this->progressBar(3);

                break;
            case 'step3':
                $this->step = 3;
                $this->importCategories();
                if ($this->vars['source'] === self::SOURCE_DB && App::plugins()->moduleExists('blogroll')) {
                    $this->step = 4;
                    echo $this->progressBar(5);
                } else {
                    $this->step = 5;
                    echo $this->progressBar(7);
                }

                break;
            case 'step4':
                $this->step = 4;
                $this->importLinks();
                $this->step = 5;
                echo $this->progressBar(7);

                break;
            case 'step5':
                $this->step        = 5;
                $this->post_offset = is_numeric($_REQUEST['offset'] ?? null) ? (int) $_REQUEST['offset'] : 0;
                $percent           = 0;
                if ($this->importPosts($percent) === -1) {
                    Http::redirect($this->getURL() . '&do=ok');
                } else {
                    echo $this->progressBar((int) ceil((float) $percent * 0.93) + 7);
                }

                break;
            case 'ok':
                $this->resetVars();
                App::blog()->triggerBlog();
                $this->step = 6;
                echo $this->progressBar(100);

                break;
        }
    }

    public function gui(): void
    {
        try {
            $this->guiprocess((string) $this->action);
        } catch (Exception $exception) {
            $this->error($exception);
        }

        switch ($this->step) {
            case 1:
                echo (new Para())
                    ->items([
                        (new Text(null, sprintf(
                            __('This will import your WordPress content as new content in the current blog: %s.'),
                            '<strong>' . Html::escapeHTML(App::blog()->name()) . '</strong>'
                        ))),
                    ])
                ->render();

                echo (new Note())
                    ->class('warning')
                    ->text(__('Please note that this process will empty your categories, blogroll, entries and comments on the current blog.'))
                ->render();

                $public_files = $this->getPublicFiles();

                $text = (new Set())
                    ->items([
                        // Must be set before file input
                        (new Hidden(['MAX_FILE_SIZE'], (string) App::config()->maxUploadSize())),
                        (new Fieldset())
                            ->legend(new Legend(
                                (new Radio(['source', 'source_xml'], $this->vars['source'] === self::SOURCE_XML))
                                    ->value(self::SOURCE_XML)
                                    ->label(new Label(__('Import from a WordPress export file (XML)'), Label::INSIDE_TEXT_AFTER))
                                    ->render()
                            ))
                            ->items([
                                (new Note())
                                    ->class('form-note')
                                    ->text(__('In WordPress, use the Tools > Export menu and choose to export all content.')),
                                (new Para())
                                    ->items([
                                        (new File('xml_file'))
                                            ->label(
                                                (new Label(
                                                    __('Upload a WordPress export file') . ' (' . sprintf(
                                                        __('maximum size %s'),
                                                        Files::size(App::config()->maxUploadSize())
                                                    ) . ')',
                                                    Label::OUTSIDE_TEXT_BEFORE
                                                ))
                                            ),
                                    ]),
                                ($public_files !== [] ?
                                    (new Para())
                                        ->items([
                                            (new Select('public_xml_file'))
                                                ->items(['-' => '', ...$public_files])
                                                ->label((new Label(__('or pick up a local file in your public directory'), Label::OUTSIDE_TEXT_BEFORE))),
                                        ]) :
                                    (new None())),
                                (new Note())
                                    ->class('form-note')
                                    ->text(__('Media files are not imported, links to them in entries are kept as is.')),
                            ]),
                        (new Fieldset())
                            ->legend(new Legend(
                                (new Radio(['source', 'source_db'], $this->vars['source'] === self::SOURCE_DB))
                                    ->value(self::SOURCE_DB)
                                    ->label(new Label(__('Import from a WordPress database'), Label::INSIDE_TEXT_AFTER))
                                    ->render()
                            ))
                            ->items([
                                (new Para())
                                    ->items([
                                        (new Text(null, __('We first need some information about your old WordPress installation.'))),
                                    ]),
                                (new Para())
                                    ->items([
                                        (new Input('db_host'))
                                            ->size(30)
                                            ->maxlength(255)
                                            ->value(Html::escapeHTML($this->vars['db_host']))
                                            ->label((new Label(__('Database Host Name:'), Label::OUTSIDE_TEXT_BEFORE))),
                                    ]),
                                (new Para())
                                    ->items([
                                        (new Input('db_name'))
                                            ->size(30)
                                            ->maxlength(255)
                                            ->value(Html::escapeHTML($this->vars['db_name']))
                                            ->label((new Label(__('Database Name:'), Label::OUTSIDE_TEXT_BEFORE))),
                                    ]),
                                (new Para())
                                    ->items([
                                        (new Input('db_user'))
                                            ->size(30)
                                            ->maxlength(255)
                                            ->value(Html::escapeHTML($this->vars['db_user']))
                                            ->label((new Label(__('Database User Name:'), Label::OUTSIDE_TEXT_BEFORE))),
                                    ]),
                                (new Para())
                                    ->items([
                                        (new Password('db_pwd'))
                                            ->size(30)
                                            ->maxlength(255)
                                            ->value(Html::escapeHTML($this->vars['db_pwd']))
                                            ->label((new Label(__('Database Password:'), Label::OUTSIDE_TEXT_BEFORE))),
                                    ]),
                                (new Para())
                                    ->items([
                                        (new Input('db_prefix'))
                                            ->size(30)
                                            ->maxlength(255)
                                            ->value(Html::escapeHTML($this->vars['db_prefix']))
                                            ->label((new Label(__('Database Tables Prefix:'), Label::OUTSIDE_TEXT_BEFORE))),
                                    ]),
                            ]),
                        (new Text('h3', __('Entries import options')))->class('vertical-separator'),
                        (new Div())
                            ->class('two-cols')
                            ->items([
                                (new Div())
                                    ->class('col')
                                    ->items([
                                        (new Note())
                                            ->text(__('WordPress and Dotclear\'s handling of categories are quite different. You can assign several categories to a single post in WordPress. In the Dotclear world, we see it more like "One category, several tags." Therefore Dotclear can only import one category per post and will chose the lowest numbered one. If you want to keep a trace of every category, you can import them as tags, with an optional prefix.')),
                                        (new Note())
                                            ->text(__('On the other hand, in WordPress, a post can not be uncategorized, and a default installation has a first category labelised <i>"Uncategorized"</i>. If you did not change that category, you can just ignore it while importing your blog, as Dotclear allows you to actually keep your posts uncategorized.')),
                                    ]),
                                (new Div())
                                    ->class('col')
                                    ->items([
                                        (new Para())
                                            ->items([
                                                (new Checkbox('ignore_first_cat', (bool) $this->vars['ignore_first_cat']))
                                                    ->value(1)
                                                    ->label((new Label(__('Ignore the first category:'), Label::INSIDE_TEXT_BEFORE))),
                                            ]),
                                        (new Para())
                                            ->items([
                                                (new Checkbox('cat_import', (bool) $this->vars['cat_import']))
                                                    ->value(1)
                                                    ->label((new Label(__('Import lowest numbered category on posts:'), Label::INSIDE_TEXT_BEFORE))),
                                            ]),
                                        (new Para())
                                            ->items([
                                                (new Checkbox('cat_as_tags', (bool) $this->vars['cat_as_tags']))
                                                    ->value(1)
                                                    ->label((new Label(__('Import all categories as tags:'), Label::INSIDE_TEXT_BEFORE))),
                                            ]),
                                        (new Para())
                                            ->items([
                                                (new Input('cat_tags_prefix'))
                                                    ->size(10)
                                                    ->maxlength(20)
                                                    ->value(Html::escapeHTML($this->vars['cat_tags_prefix']))
                                                    ->label((new Label(__('Prefix such tags with:'), Label::OUTSIDE_TEXT_BEFORE))),
                                            ]),
                                        (new Para())
                                            ->items([
                                                (new Number('post_limit', 0, 999))
                                                    ->value(Html::escapeHTML((string) $this->vars['post_limit']))
                                                    ->label((new Label(__('Number of entries to import at once:'), Label::OUTSIDE_TEXT_BEFORE))),
                                            ]),
                                    ]),
                            ]),
                        (new Text('h3', __('Content filters')))->class('vertical-separator'),
                        (new Note())
                            ->text(__('You may want to process your post and/or comment content with the following filters.')),
                        (new Para())
                            ->items([
                                (new Select('post_formater'))
                                    ->items($this->formaters)
                                    ->default(Html::escapeHTML($this->vars['post_formater']))
                                    ->label((new Label(__('Post content formatter:'), Label::OUTSIDE_TEXT_BEFORE))),
                            ]),
                        (new Para())
                            ->items([
                                (new Select('comment_formater'))
                                    ->items($this->formaters)
                                    ->default(Html::escapeHTML($this->vars['comment_formater']))
                                    ->label((new Label(__('Comment content formatter:'), Label::OUTSIDE_TEXT_BEFORE))),
                            ]),
                    ])
                ->render();

                printf(
                    $this->imForm(1, __('General information'), __('Import my blog now'), true),
                    $text
                );

                break;
            case 2:
                printf(
                    $this->imForm(2, __('Importing users')),
                    $this->autoSubmit()
                );

                break;
            case 3:
                printf(
                    $this->imForm(3, __('Importing categories')),
                    $this->autoSubmit()
                );

                break;
            case 4:
                printf(
                    $this->imForm(4, __('Importing blogroll')),
                    $this->autoSubmit()
                );

                break;
            case 5:
                $text = sprintf(
                    __('Importing entries from %1$d to %2$d / %3$d'),
                    $this->post_offset,
                    min([$this->post_offset + $this->post_limit, $this->vars['post_count']]),
                    $this->vars['post_count']
                );
                printf(
                    $this->imForm(5, $text),
                    (new Hidden(['offset'], (string) $this->post_offset))->render() .
                    $this->autoSubmit()
                );

                break;
            case 6:
                echo (new Set())
                    ->items([
                        (new Text('h3', __('Please read carefully')))->class('vertical-separator'),
                        (new Note())
                            ->class('message')
                            ->text(__('Every newly imported user has received a random password ' .
                            'and will need to ask for a new one by following the "I forgot my password" link on the login page ' .
                            '(Their registered email address has to be valid.)')),
                        (new Note())
                            ->class('message')
                            ->text(__('Users imported from a WordPress export file have limited permissions on the blog (the file does not contain their roles), you may change them in users management.')),
                    ])
                ->render();

                $this->congratMessage();

                break;
        }
    }

    /**
     * Return a simple form for step by step process.
     *
     * @param   int     $step           The step
     * @param   string  $legend         The legend
     * @param   string  $submit_value   The submit value
     * @param   bool    $upload         Form with file upload
     */
    protected function imForm(int $step, string $legend, ?string $submit_value = null, bool $upload = false): string
    {
        if (!(bool) $submit_value) {
            $submit_value = __('next step') . ' >';
        }

        $form = (new Form('im-form'))
            ->method('post')
            ->action($this->getURL(true));

        if ($upload) {
            $form->enctype('multipart/form-data');
        }

        return $form
            ->fields([
                (new Text('h3', $legend))->class('vertical-separator'),
                ...My::hiddenFields(),
                (new Div())->items([
                    (new Hidden(['do'], 'step' . $step)),
                    (new Text(null, '%s')),
                ]),
                (new Para())->class('vertical-separator')->items([
                    (new Submit('im-form-submit', $submit_value)),
                ]),
                (new Note())
                    ->class(['form-note', 'info'])
                    ->text(__('Depending on the size of your blog, it could take a few minutes.')),
            ])
        ->render();
    }

    /**
     * Error display.
     *
     * @param   Exception   $e  The error
     */
    protected function error(Exception $e): void
    {
        App::backend()->notices()->error('<strong>' . __('Errors:') . '</strong>' . '<p>' . $e->getMessage() . '</p>', false, false);
    }

    // Sources

    /**
     * Get the WordPress export files from blog public directory.
     *
     * @return  array<string, string>   The public files (filename, path).
     */
    protected function getPublicFiles(): array
    {
        $public_files = [];
        $dir          = @dir(App::blog()->publicPath());
        if ($dir !== false) {
            while (($entry = $dir->read()) !== false) {
                $entry_path = $dir->path . '/' . $entry;
                if (str_ends_with(strtolower($entry), '.xml') && is_file($entry_path) && is_readable($entry_path) && WpXmlReader::check($entry_path)) {
                    $public_files[$entry] = $entry_path;
                }
            }

            $dir->close();
        }

        ksort($public_files);

        return $public_files;
    }

    /**
     * Set the WordPress export file from upload or public directory.
     *
     * @throws  Exception
     */
    protected function setXmlFile(): void
    {
        $public = is_string($public = $_POST['public_xml_file'] ?? '') ? $public : '';

        if (isset($_FILES['xml_file']) && is_array($_FILES['xml_file']) && is_string($_FILES['xml_file']['name'] ?? null) && $_FILES['xml_file']['name'] !== '') {
            /**
             * @var array{name: string, type: string, size: int, tmp_name: string, error?: int, full_path: string}  $upload
             */
            $upload = $_FILES['xml_file'];
            Files::uploadStatus($upload);

            $file = App::config()->cacheRoot() . '/wp-import-' . md5(uniqid('', true)) . '.xml';
            if (!move_uploaded_file($upload['tmp_name'], $file)) {
                throw new Exception(__('Unable to move uploaded file.'));
            }

            if (!WpXmlReader::check($file)) {
                @unlink($file);

                throw new Exception(__('This file is not a WordPress export file.'));
            }

            $this->cleanFile();
            $this->vars['xml_file']   = $file;
            $this->vars['xml_unlink'] = 1;
        } elseif ($public !== '' && in_array($public, $this->getPublicFiles(), true)) {
            $this->cleanFile();
            $this->vars['xml_file']   = $public;
            $this->vars['xml_unlink'] = 0;
        } elseif ($this->vars['xml_file'] === '' || !is_file($this->vars['xml_file'])) {
            throw new Exception(__('Please choose a WordPress export file.'));
        }

        try {
            // Scan and check file
            $this->xml();
        } catch (Exception $exception) {
            $this->cleanFile();
            $this->writeVars();

            throw $exception;
        }
    }

    /**
     * WordPress export file reader init.
     *
     * @throws  Exception
     */
    protected function xml(): WpXmlReader
    {
        if (!$this->wordpress_xml instanceof WpXmlReader) {
            $this->wordpress_xml = new WpXmlReader($this->vars['xml_file']);
        }

        return $this->wordpress_xml;
    }

    /**
     * DB init.
     *
     * @throws  Exception
     */
    protected function db(): ConnectionInterface
    {
        if ($this->wordpress_db instanceof ConnectionInterface) {
            return $this->wordpress_db;
        }

        $db = App::db()->newCon('mysqli', $this->vars['db_host'], $this->vars['db_name'], $this->vars['db_user'], $this->vars['db_pwd']);

        $rs = new MetaRecord($db->select("SHOW TABLES LIKE '" . $db->escapeStr(addcslashes($this->vars['db_prefix'], '%_')) . "%'"));
        if ($rs->isEmpty()) {
            throw new Exception(__('WordPress tables not found.'));
        }

        while ($rs->fetch()) {
            $table = $rs->strField(0);
            if ($table !== '') {
                $this->has_table[$table] = true;
            }
        }

        # Read data as they were written, according to WordPress tables charset
        $rs_status = new MetaRecord($db->select("SHOW TABLE STATUS LIKE '" . $db->escapeStr(addcslashes($this->dbTable('posts'), '%_')) . "'"));

        $collation = strtolower($rs_status->strField('Collation'));
        $charset   = match (true) {
            str_starts_with($collation, 'utf8mb4') => 'utf8mb4',
            str_starts_with($collation, 'utf8')    => 'utf8',
            // Old WordPress versions wrote UTF-8 strings in latin1 tables
            str_starts_with($collation, 'latin1') => 'latin1',
            default                               => '',
        };

        if ($charset !== '') {
            $db->execute('SET NAMES ' . $charset);
        } else {
            try {
                $db->execute('SET NAMES DEFAULT');
            } catch (Exception) {
            }

            $db->execute('SET CHARACTER SET DEFAULT');
            $db->execute('SET COLLATION_CONNECTION = DEFAULT');
            $db->execute('SET COLLATION_SERVER = DEFAULT');
            $db->execute('SET CHARACTER_SET_SERVER = DEFAULT');
            $db->execute('SET CHARACTER_SET_DATABASE = DEFAULT');
        }

        $this->wordpress_db = $db;

        $sql                      = new SelectStatement($db);
        $this->vars['post_count'] = $sql
            ->column($sql->count('ID'))
            ->from($this->dbTable('posts'))
            ->where($this->dbPostsWhere())
            ->select()
            ?->cardinal() ?? 0;

        return $db;
    }

    /**
     * Close WordPress database connection.
     */
    protected function closeDb(): void
    {
        if ($this->wordpress_db instanceof ConnectionInterface) {
            $this->wordpress_db->close();
            $this->wordpress_db = null;
        }
    }

    /**
     * Get a WordPress table name.
     *
     * @param   string  $table  The table name, without prefix
     */
    protected function dbTable(string $table): string
    {
        return $this->vars['db_prefix'] . $table;
    }

    /**
     * Get WordPress entries SQL condition.
     */
    protected function dbPostsWhere(string $alias = ''): string
    {
        $sql = new SelectStatement();

        return $alias . 'post_type' . $sql->in(['post', 'page']) .
            ' AND ' . $alias . 'post_status NOT' . $sql->in(self::SKIPPED_STATUS) . ' ';
    }

    /**
     * Get a WordPress option.
     *
     * @param   string  $name   The option name
     */
    protected function dbOption(string $name): string
    {
        $sql = new SelectStatement($this->db());

        return $sql
            ->column('option_value')
            ->from($this->dbTable('options'))
            ->where('option_name = ' . $sql->quote($name))
            ->select()
            ?->strField(0) ?? '';
    }

    /**
     * Get users.
     *
     * @return  list<WpUser>
     */
    protected function readUsers(): array
    {
        if ($this->vars['source'] === self::SOURCE_XML) {
            return $this->xml()->users();
        }

        $db    = $this->db();
        $users = [];

        $sql = new SelectStatement($db);
        $rs  = $sql
            ->from($this->dbTable('users'))
            ->order('ID ASC')
            ->select()
            ?? throw new Exception(__('Unable to read WordPress users.'));

        while ($rs->fetch()) {
            $user = [
                'wp_id'        => $rs->intField('ID'),
                'login'        => $rs->strField('user_login'),
                'email'        => $rs->strField('user_email'),
                'url'          => $rs->strField('user_url'),
                'display_name' => $rs->strField('display_name'),
                'registered'   => $rs->strField('user_registered'),
                'first_name'   => '',
                'last_name'    => '',
                'description'  => '',
                'rich_editing' => null,
                'role'         => '',
            ];

            $level = null;

            $sql     = new SelectStatement($db);
            $rs_meta = $sql
                ->column(['meta_key', 'meta_value'])
                ->from($this->dbTable('usermeta'))
                ->where('user_id = ' . $user['wp_id'])
                ->select()
                ?? throw new Exception(__('Unable to read WordPress user metadata.'));

            while ($rs_meta->fetch()) {
                $meta_value = $rs_meta->strField('meta_value');
                switch ($rs_meta->strField('meta_key')) {
                    case 'first_name':
                        $user['first_name'] = $meta_value;

                        break;
                    case 'last_name':
                        $user['last_name'] = $meta_value;

                        break;
                    case 'description':
                        $user['description'] = $meta_value;

                        break;
                    case 'rich_editing':
                        $user['rich_editing'] = $meta_value === 'true';

                        break;
                    case $this->vars['db_prefix'] . 'capabilities':
                        // Serialized array of roles
                        $caps = @unserialize($meta_value, ['allowed_classes' => false]);
                        if (is_array($caps)) {
                            foreach (['administrator', 'editor', 'author', 'contributor', 'subscriber'] as $role) {
                                if (isset($caps[$role]) && (bool) $caps[$role]) {
                                    $user['role'] = $role;

                                    break;
                                }
                            }
                        }

                        break;
                    case $this->vars['db_prefix'] . 'user_level':
                        // Deprecated in WordPress but still there
                        $level = (int) $meta_value;

                        break;
                }
            }

            if ($user['role'] === '' && $level !== null) {
                $user['role'] = match (true) {
                    $level >= 8  => 'administrator',
                    $level >= 5  => 'editor',
                    $level >= 2  => 'author',
                    $level === 1 => 'contributor',
                    default      => 'subscriber',
                };
            }

            $users[] = $user;
        }

        return $users;
    }

    /**
     * Get categories, sorted by WordPress term id.
     *
     * @return  list<WpCategory>
     */
    protected function readCategories(): array
    {
        if ($this->vars['source'] === self::SOURCE_XML) {
            return $this->xml()->categories();
        }

        $sql = new SelectStatement($this->db());
        $rs  = $sql
            ->column(['t.term_id', 't.name', 't.slug', 'x.description', 'x.parent'])
            ->from([
                $sql->as($this->dbTable('terms'), 't'),
                $sql->as($this->dbTable('term_taxonomy'), 'x'),
            ])
            ->where('x.taxonomy = ' . $sql->quote('category'))
            ->and('t.term_id = x.term_id')
            ->order('t.term_id ASC')
            ->select()
            ?? throw new Exception(__('Unable to read WordPress categories.'));

        $categories = [];
        $slugs      = [];
        $parents    = [];
        while ($rs->fetch()) {
            $term_id = $rs->intField('term_id');
            $slug    = rawurldecode($rs->strField('slug'));

            $slugs[$term_id]   = $slug;
            $parents[$term_id] = $rs->intField('parent');
            $categories[]      = [
                'term_id'     => $term_id,
                'slug'        => $slug,
                'name'        => $rs->strField('name'),
                'description' => $rs->strField('description'),
                'parent'      => '',
            ];
        }

        // Parents as slug, as in WordPress export file
        foreach ($categories as $k => $category) {
            $categories[$k]['parent'] = $slugs[$parents[$category['term_id']]] ?? '';
        }

        return $categories;
    }

    /**
     * Get the slug of the WordPress default category ("Uncategorized").
     */
    protected function readDefaultCategory(): string
    {
        $term_id = 1;
        if ($this->vars['source'] === self::SOURCE_DB) {
            $option = $this->dbOption('default_category');
            if (is_numeric($option)) {
                $term_id = (int) $option;
            }
        }

        $categories = $this->readCategories();
        foreach ($categories as $category) {
            if ($category['term_id'] === $term_id) {
                return $category['slug'];
            }
        }

        // Old export files have no term id, use WordPress default category slug
        foreach ($categories as $category) {
            if ($category['slug'] === 'uncategorized') {
                return $category['slug'];
            }
        }

        return '';
    }

    /**
     * Get links.
     *
     * @return  list<WpLink>
     */
    protected function readLinks(): array
    {
        $links = [];
        if ($this->vars['source'] !== self::SOURCE_DB) {
            return $links;
        }

        $db = $this->db();
        if (!isset($this->has_table[$this->dbTable('links')])) {
            return $links;
        }

        $sql = new SelectStatement($db);
        $rs  = $sql
            ->from($this->dbTable('links'))
            ->order('link_id ASC')
            ->select()
            ?? throw new Exception(__('Unable to read WordPress links.'));

        while ($rs->fetch()) {
            $links[] = [
                'url'         => $rs->strField('link_url'),
                'name'        => $rs->strField('link_name'),
                'description' => $rs->strField('link_description'),
                'rel'         => $rs->strField('link_rel'),
            ];
        }

        return $links;
    }

    /**
     * Get entries.
     *
     * @param   int     $offset     The offset
     * @param   int     $limit      The limit
     *
     * @return  iterable<int, WpPost>
     */
    protected function readPosts(int $offset, int $limit): iterable
    {
        if ($this->vars['source'] === self::SOURCE_XML) {
            return $this->xml()->posts($offset, $limit);
        }

        $db = $this->db();

        $sql = new SelectStatement($db);
        $rs  = $sql
            ->column(['p.*', 'u.user_login AS author_login', 'u.user_nicename AS author_nicename'])
            ->from($sql->as($this->dbTable('posts'), 'p'))
            ->join('LEFT JOIN ' . $sql->as($this->dbTable('users'), 'u') . ' ON u.ID = p.post_author')
            ->where($this->dbPostsWhere('p.'))
            ->order('p.ID ASC')
            ->limit([$offset, $limit])
            ->select()
            ?? throw new Exception(__('Unable to read WordPress posts.'));

        $posts = [];
        while ($rs->fetch()) {
            $wp_id = $rs->intField('ID');

            // Categories and tags (terms are linked to posts through term_taxonomy_id, not term_id)
            $categories = [];
            $tags       = [];

            $sql      = new SelectStatement($db);
            $rs_terms = $sql
                ->column(['t.term_id', 't.name', 't.slug', 'x.taxonomy'])
                ->from([
                    $sql->as($this->dbTable('terms'), 't'),
                    $sql->as($this->dbTable('term_taxonomy'), 'x'),
                    $sql->as($this->dbTable('term_relationships'), 'r'),
                ])
                ->where('t.term_id = x.term_id')
                ->and('x.taxonomy' . $sql->in(['category', 'post_tag']))
                ->and('x.term_taxonomy_id = r.term_taxonomy_id')
                ->and('r.object_id = ' . $wp_id)
                ->order('t.term_id ASC')
                ->select()
                ?? throw new Exception(__('Unable to read WordPress terms.'));

            while ($rs_terms->fetch()) {
                $name = $rs_terms->strField('name');
                if ($rs_terms->strField('taxonomy') === 'category') {
                    $categories[] = ['slug' => rawurldecode($rs_terms->strField('slug')), 'name' => $name];
                } elseif ($name !== '') {
                    $tags[] = $name;
                }
            }

            // Comments
            $comments = [];

            $sql         = new SelectStatement($db);
            $rs_comments = $sql
                ->from($this->dbTable('comments'))
                ->where('comment_post_ID = ' . $wp_id)
                ->order('comment_ID ASC')
                ->select()
                ?? throw new Exception(__('Unable to read WordPress comments.'));

            while ($rs_comments->fetch()) {
                $comments[] = [
                    'author'   => $rs_comments->strField('comment_author'),
                    'email'    => $rs_comments->strField('comment_author_email'),
                    'url'      => $rs_comments->strField('comment_author_url'),
                    'ip'       => $rs_comments->strField('comment_author_IP'),
                    'date'     => $rs_comments->strField('comment_date'),
                    'content'  => $rs_comments->strField('comment_content'),
                    'approved' => $rs_comments->strField('comment_approved'),
                    'type'     => $rs_comments->strField('comment_type'),
                ];
            }

            $post = [
                'wp_id'          => $wp_id,
                'author'         => $rs->strField('author_login'),
                'title'          => $rs->strField('post_title'),
                'date'           => $rs->strField('post_date'),
                'modified'       => $rs->strField('post_modified'),
                'name'           => rawurldecode($rs->strField('post_name')),
                'type'           => $rs->strField('post_type'),
                'status'         => $rs->strField('post_status'),
                'password'       => $rs->strField('post_password'),
                'comment_status' => $rs->strField('comment_status'),
                'ping_status'    => $rs->strField('ping_status'),
                'content'        => $rs->strField('post_content'),
                'url'            => '',
                'categories'     => $categories,
                'tags'           => $tags,
                'pings'          => array_values(array_filter(array_map(trim(...), preg_split('/\s+/', $rs->strField('pinged')) ?: []), fn (string $url): bool => $url !== '')),
                'comments'       => $comments,
            ];

            if ($post['type'] === 'post' && $this->vars['permalink_template'] !== '') {
                $post['url'] = $this->dbPermalink($post, $rs->strField('author_nicename'));
            }

            $posts[] = $post;
        }

        return $posts;
    }

    /**
     * Build entry URL from WordPress permalink structure.
     *
     * @param   WpPost  $post       The entry
     * @param   string  $author     The author nicename
     */
    protected function dbPermalink(array $post, string $author): string
    {
        $ts = (int) strtotime($post['date']);

        $url = str_replace(
            $this->permalink_tags,
            [
                date('Y', $ts),
                date('m', $ts),
                date('d', $ts),
                date('H', $ts),
                date('i', $ts),
                date('s', $ts),
                $post['name'] !== '' ? $post['name'] : (string) $post['wp_id'],
                (string) $post['wp_id'],
                $this->dbCategoryPath($post['categories'][0]['slug'] ?? ''),
                $author,
            ],
            $this->vars['permalink_template']
        );

        return trim($url, '/');
    }

    /**
     * Get a category path (parents slugs and category slug), as in WordPress permalinks.
     *
     * @param   string  $slug   The category slug
     */
    protected function dbCategoryPath(string $slug): string
    {
        if ($slug === '') {
            return '';
        }

        if ($this->category_parents === null) {
            $this->category_parents = [];
            foreach ($this->readCategories() as $category) {
                $this->category_parents[$category['slug']] = $category['parent'];
            }
        }

        $path = [$slug];
        // Limit depth to avoid infinite loop on broken data
        while (count($path) < 20 && ($parent = $this->category_parents[$path[0]] ?? '') !== '' && !in_array($parent, $path, true)) {
            array_unshift($path, $parent);
        }

        return implode('/', $path);
    }

    // Import

    /**
     * Get Dotclear permissions from WordPress role.
     *
     * @param   string  $role   The role
     *
     * @return  array<string, bool>
     */
    protected function rolePermissions(string $role): array
    {
        return match ($role) {
            'administrator' => [
                'admin' => true,
            ],
            'editor' => [
                'contentadmin' => true,
                'categories'   => true,
                'media_admin'  => true,
                'pages'        => true,
                'blogroll'     => true,
            ],
            'author' => [
                'contentadmin' => true,
                'media'        => true,
            ],
            'subscriber' => [],
            // Contributor and unknown role (export file)
            default => [
                'usage'   => true,
                'publish' => true,
                'delete'  => true,
            ],
        };
    }

    /**
     * Users import.
     */
    protected function importUsers(): void
    {
        $users = $this->readUsers();

        try {
            $this->con->begin();

            foreach ($users as $user) {
                $user_id = (string) preg_replace('/[^A-Za-z0-9@._-]/', '-', $user['login']);
                if ($user_id === '') {
                    continue;
                }

                if (App::users()->userExists($user_id)) {
                    // Same user (same login and email, ie: second import), keep it as entries author
                    if ($user['email'] !== '' && App::users()->getUser($user_id)->strField('user_email') === $user['email']) {
                        $this->vars['user_ids'][$user['login']] = $user_id;
                    }

                    continue;
                }

                $this->vars['user_ids'][$user['login']] = $user_id;

                $cur = App::auth()->openUserCursor();
                $cur->setStrField('user_id', $user_id);
                $cur->setStrField('user_pwd', Crypt::createPassword());
                $cur->setStrField('user_displayname', Txt::cleanStr($user['display_name']));
                $cur->setStrField('user_firstname', Txt::cleanStr($user['first_name']));
                $cur->setStrField('user_name', Txt::cleanStr($user['last_name']));
                $cur->setStrField('user_desc', Txt::cleanStr($user['description']));
                $cur->setStrField('user_email', $user['email']);
                $cur->setStrField('user_url', $user['url']);
                if ($user['registered'] !== '' && !str_starts_with($user['registered'], '0000')) {
                    $cur->setStrField('user_creadt', $user['registered']);
                }
                $cur->setStrField('user_lang', App::blog()->settings()->get('system')->getStr('lang'));
                $cur->setStrField('user_tz', App::blog()->settings()->get('system')->getStr('blog_timezone'));
                if ($user['rich_editing'] !== null) {
                    $cur->setField('user_options', new ArrayObject([
                        'enable_wysiwyg' => $user['rich_editing'],
                    ]));
                }
                if ($user['role'] === 'subscriber') {
                    $cur->setIntField('user_status', App::status()->user()::DISABLED);
                }

                App::users()->addUser($cur);
                App::users()->setUserBlogPermissions(
                    $user_id,
                    $this->blog_id,
                    $this->rolePermissions($user['role'])
                );
            }

            $this->con->commit();
            $this->writeVars();
        } catch (Exception $exception) {
            $this->con->rollback();

            throw $exception;
        } finally {
            $this->closeDb();
        }
    }

    /**
     * Categories import.
     */
    protected function importCategories(): void
    {
        try {
            $this->vars['ignored_cat'] = (bool) $this->vars['ignore_first_cat'] ? $this->readDefaultCategory() : '';

            // Keep categories to import and build tree
            $categories = [];
            foreach ($this->readCategories() as $category) {
                if ($category['slug'] !== '' && $category['slug'] !== $this->vars['ignored_cat'] && !isset($categories[$category['slug']])) {
                    $categories[$category['slug']] = $category;
                }
            }

            $children = [];
            foreach ($categories as $slug => $category) {
                // Unknown or ignored parent: set as root category
                $parent              = isset($categories[$category['parent']]) && $category['parent'] !== $slug ? $category['parent'] : '';
                $children[$parent][] = $slug;
            }

            $sql = new DeleteStatement();
            $sql
                ->from($this->prefix . App::blog()->categories()::CATEGORY_TABLE_NAME)
                ->where('blog_id = ' . $sql->quote($this->blog_id))
                ->delete();

            $this->vars['cat_ids'] = [];

            $ord = 2;
            $this->insertCategories($categories, $children, '', '', $ord);

            $this->writeVars();
        } finally {
            $this->closeDb();
        }
    }

    /**
     * Insert categories recursively (nested set).
     *
     * @param   array<string, WpCategory>           $categories     The categories
     * @param   array<string, list<string>>         $children       The children slugs by parent slug
     * @param   string                              $parent         The parent slug
     * @param   string                              $parent_url     The parent Dotclear URL
     * @param   int                                 $ord            The current nested set position
     */
    protected function insertCategories(array $categories, array $children, string $parent, string $parent_url, int &$ord): void
    {
        foreach ($children[$parent] ?? [] as $slug) {
            $category = $categories[$slug];
            $cat_url  = ($parent_url !== '' ? $parent_url . '/' : '') . Txt::cleanStr($slug);

            $sql        = new SelectStatement();
            $new_cat_id = $sql
                ->column($sql->max('cat_id'))
                ->from($this->prefix . App::blog()->categories()::CATEGORY_TABLE_NAME)
                ->select()
                ?->cardinal() ?? 0;
            $new_cat_id++;

            $cur = App::blog()->categories()->openCategoryCursor();
            $cur->setIntField('cat_id', $new_cat_id);
            $cur->setStrField('blog_id', $this->blog_id);
            $cur->setStrField('cat_title', Txt::cleanStr($category['name'] !== '' ? $category['name'] : $slug));
            $cur->setStrField('cat_desc', Txt::cleanStr($category['description']));
            $cur->setStrField('cat_url', $cat_url);

            // Nested set: right position depends on descendants count
            $cat_lft = $ord;
            $cat_rgt = $cat_lft + 1 + 2 * $this->countDescendants($children, $slug);
            $cur->setIntField('cat_lft', $cat_lft);
            $cur->setIntField('cat_rgt', $cat_rgt);
            $cur->insert();

            $this->vars['cat_ids'][$slug] = $new_cat_id;

            // Then children, inside parent bounds
            $sub_ord = $cat_lft + 1;
            $this->insertCategories($categories, $children, $slug, $cat_url, $sub_ord);

            $ord = $cat_rgt + 1;
        }
    }

    /**
     * Count descendants of a category.
     *
     * @param   array<string, list<string>>     $children   The children slugs by parent slug
     * @param   string                          $slug       The category slug
     */
    protected function countDescendants(array $children, string $slug): int
    {
        $count = 0;
        foreach ($children[$slug] ?? [] as $child) {
            $count += 1 + $this->countDescendants($children, $child);
        }

        return $count;
    }

    /**
     * Blogroll import.
     */
    protected function importLinks(): void
    {
        try {
            $links = $this->readLinks();

            $sql = new DeleteStatement();
            $sql
                ->from($this->prefix . Blogroll::LINK_TABLE_NAME)
                ->where('blog_id = ' . $sql->quote($this->blog_id))
                ->delete();

            foreach ($links as $link) {
                $cur = $this->con->openCursor($this->prefix . Blogroll::LINK_TABLE_NAME);
                $cur->setStrField('blog_id', $this->blog_id);
                $cur->setStrField('link_href', Txt::cleanStr($link['url']));
                $cur->setStrField('link_title', Txt::cleanStr($link['name']));
                $cur->setStrField('link_desc', Txt::cleanStr($link['description']));
                $cur->setStrField('link_xfn', Txt::cleanStr($link['rel']));

                $sql     = new SelectStatement();
                $link_id = $sql
                    ->column($sql->max('link_id'))
                    ->from($this->prefix . Blogroll::LINK_TABLE_NAME)
                    ->select()
                    ?->cardinal() ?? 0;
                $link_id++;

                $cur->setIntField('link_id', $link_id);
                $cur->insert();
            }
        } finally {
            $this->closeDb();
        }
    }

    /**
     * Entries import.
     *
     * @param   int     $percent    The percent
     */
    protected function importPosts(int &$percent): ?int
    {
        try {
            if ($this->vars['source'] === self::SOURCE_DB) {
                $plink                            = $this->dbOption('permalink_structure');
                $this->vars['permalink_template'] = trim($plink, '/');
                $this->writeVars();
            }

            if ($this->post_offset === 0) {
                $sql = new DeleteStatement();
                $sql
                    ->from($this->prefix . App::blog()::POST_TABLE_NAME)
                    ->where('blog_id = ' . $sql->quote($this->blog_id))
                    ->delete();
            }

            $count = 0;
            foreach ($this->readPosts($this->post_offset, $this->post_limit) as $post) {
                $this->importPost($post);
                $count++;
            }
        } finally {
            $this->closeDb();
        }

        if ($count < $this->post_limit) {
            return -1;
        }

        $this->post_offset += $this->post_limit;
        if ($this->vars['post_count'] > 0 && $this->post_offset >= $this->vars['post_count']) {
            return -1;
        }

        $percent = $this->vars['post_count'] === 0 || $this->post_offset > $this->vars['post_count'] ? 100 : (int) ($this->post_offset * 100 / $this->vars['post_count']);

        return null;
    }

    /**
     * Clean WordPress entry content.
     *
     * Remove block editor (Gutenberg) delimiters and page breaks.
     *
     * @param   string  $content    The content
     */
    protected function cleanContent(string $content): string
    {
        $content = (string) preg_replace('#<!--\s*/?wp:.*?-->(\r?\n)?#s', '', $content);
        $content = (string) preg_replace('#<!--nextpage-->#', '', $content);

        return trim($content);
    }

    /**
     * Add paragraphs and line breaks to a text, like WordPress does on display.
     *
     * Content from WordPress classic editor has no paragraphs (added by WordPress on display).
     * Only used with xhtml format, for content without any block element.
     *
     * @param   string  $content    The content
     */
    protected function autop(string $content): string
    {
        if ($this->vars['post_formater'] !== 'xhtml' || $content === '' || preg_match('#<(p|div|ul|ol|table|blockquote|h[1-6]|pre|figure)[\s>]#i', $content) === 1) {
            return $content;
        }

        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $blocks  = preg_split('#\n\s*\n#', $content) ?: [];

        $res = [];
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            $res[] = '<p>' . str_replace("\n", "<br />\n", $block) . '</p>';
        }

        return implode("\n\n", $res);
    }

    /**
     * Get a valid date.
     *
     * @param   string  ...$dates   The dates to try, first valid one is used
     */
    protected function cleanDate(string ...$dates): string
    {
        foreach ($dates as $date) {
            if ($date !== '' && !str_starts_with($date, '0000') && strtotime($date) !== false) {
                return $date;
            }
        }

        return date('Y-m-d H:i:s');
    }

    /**
     * Entry import.
     *
     * @param   WpPost  $post   The entry
     */
    protected function importPost(array $post): void
    {
        $post_dt  = $this->cleanDate($post['date'], $post['modified']);
        $post_upd = $this->cleanDate($post['modified'], $post_dt);

        $cur = App::blog()->openPostCursor();
        $cur->setStrField('blog_id', $this->blog_id);
        $cur->setStrField('user_id', $this->vars['user_ids'][$post['author']] ?? App::auth()->userID());
        $cur->setStrField('post_dt', $post_dt);
        $cur->setStrField('post_creadt', $post_dt);
        $cur->setStrField('post_upddt', $post_upd);
        $cur->setStrField('post_title', Txt::cleanStr($post['title']));

        if ($cur->strField('post_title') === '') {
            $cur->setStrField('post_title', 'No title');
        }

        // Categories (ignored category excepted)
        $categories = array_values(array_filter(
            $post['categories'],
            fn (array $category): bool => $category['slug'] !== $this->vars['ignored_cat'] || $this->vars['ignored_cat'] === ''
        ));

        if ((bool) $this->vars['cat_import']) {
            // Lowest numbered category (categories have been inserted by WordPress term id order)
            $cat_ids = [];
            foreach ($categories as $category) {
                if (isset($this->vars['cat_ids'][$category['slug']])) {
                    $cat_ids[] = $this->vars['cat_ids'][$category['slug']];
                }
            }

            if ($cat_ids !== []) {
                $cur->setIntField('cat_id', min($cat_ids));
            }
        }

        $post_url = $post['url'];
        if ($post_url === '' && $post['type'] === 'page') {
            $post_url = $post['name'];
        }
        $cur->setStrField('post_url', substr($post_url, 0, 255));

        $cur->setStrField('post_format', $this->vars['post_formater']);

        $_post_content = preg_split('#<!--more(.*?)?-->#', $this->cleanContent($post['content']), 2) ?: [''];
        if (count($_post_content) === 1) {
            $cur->setStrField('post_excerpt', null);
            $cur->setStrField('post_excerpt_xhtml', null);
            $cur->setStrField('post_content', Txt::cleanStr($this->autop(trim($_post_content[0]))));
        } else {
            $cur->setStrField('post_excerpt', Txt::cleanStr($this->autop(trim($_post_content[0]))));
            $cur->setStrField('post_content', Txt::cleanStr($this->autop(trim($_post_content[1]))));
        }

        $cur->setStrField(
            'post_content_xhtml',
            App::formater()->callEditorFormater('dcLegacyEditor', $this->vars['post_formater'], $cur->strField('post_content'))
        );
        if ($cur->strField('post_excerpt') !== '') {
            $cur->setStrField(
                'post_excerpt_xhtml',
                App::formater()->callEditorFormater('dcLegacyEditor', $this->vars['post_formater'], $cur->strField('post_excerpt'))
            );
        }

        $cur->setIntField('post_status', match ($post['status']) {
            'publish'          => App::status()->post()::PUBLISHED,
            'future'           => App::status()->post()::SCHEDULED,
            'draft', 'private' => App::status()->post()::UNPUBLISHED,
            default            => App::status()->post()::PENDING,
        });

        $cur->setStrField('post_type', $post['type']);
        $cur->setStrField('post_password', $post['password'] !== '' ? $post['password'] : null);
        $cur->setBoolField('post_open_comment', $post['comment_status'] === 'open');
        $cur->setBoolField('post_open_tb', $post['ping_status'] === 'open');

        $cur->setStrField('post_words', implode(' ', Txt::splitWords(
            $cur->strField('post_title') . ' ' .
            $cur->strField('post_excerpt_xhtml') . ' ' .
            $cur->strField('post_content_xhtml')
        )));

        $sql         = new SelectStatement();
        $new_post_id = $sql
            ->column($sql->max('post_id'))
            ->from($this->prefix . App::blog()::POST_TABLE_NAME)
            ->select()
            ?->cardinal() ?? 0;
        $new_post_id++;

        $cur->setIntField('post_id', $new_post_id);

        $cur->setStrField('post_url', App::blog()->getPostURL($cur->strField('post_url'), $cur->strField('post_dt'), $cur->strField('post_title'), $cur->intField('post_id')));

        $cur->insert();

        $this->importComments($post['comments'], $new_post_id);
        $this->importPings($post['pings'], $new_post_id, $post_dt);

        # Create tags
        foreach ($post['tags'] as $tag) {
            App::meta()->setPostMeta($new_post_id, 'tag', Txt::cleanStr($tag));
        }

        if ((bool) $this->vars['cat_as_tags']) {
            foreach ($categories as $category) {
                $name = $category['name'] !== '' ? $category['name'] : $category['slug'];
                App::meta()->setPostMeta($new_post_id, 'tag', Txt::cleanStr($this->vars['cat_tags_prefix'] . $name));
            }
        }
    }

    /**
     * Comments import.
     *
     * @param   list<WpComment>     $comments       The comments
     * @param   int                 $new_post_id    The new post identifier
     */
    protected function importComments(array $comments, int $new_post_id): void
    {
        $count_c = 0;
        $count_t = 0;

        foreach ($comments as $comment) {
            if (!in_array($comment['type'], self::COMMENT_TYPES, true)) {
                continue;
            }

            $cur = App::blog()->openCommentCursor();
            $cur->setIntField('post_id', $new_post_id);
            $cur->setStrField('comment_author', Txt::cleanStr($comment['author']));
            $cur->setIntField('comment_status', match ($comment['approved']) {
                '1'     => App::status()->comment()::PUBLISHED,
                '0'     => App::status()->comment()::PENDING,
                'spam'  => App::status()->comment()::JUNK,
                default => App::status()->comment()::UNPUBLISHED,
            });
            $cur->setStrField('comment_dt', $this->cleanDate($comment['date']));
            $cur->setStrField('comment_email', Txt::cleanStr($comment['email']));
            $cur->setStrField('comment_content', App::formater()->callEditorFormater('dcLegacyEditor', $this->vars['comment_formater'], Txt::cleanStr($comment['content'])));
            $cur->setStrField('comment_ip', $comment['ip']);
            $cur->setBoolField('comment_trackback', in_array($comment['type'], ['trackback', 'pingback'], true));
            $cur->setStrField('comment_site', substr(Txt::cleanStr($comment['url']), 0, 255));
            if ($cur->strField('comment_site') === '') {
                $cur->setStrField('comment_site', null);
            }

            $cur->setStrField('comment_words', implode(' ', Txt::splitWords($cur->strField('comment_content'))));

            $sql            = new SelectStatement();
            $new_comment_id = $sql
                ->column($sql->max('comment_id'))
                ->from($this->prefix . App::blog()::COMMENT_TABLE_NAME)
                ->select()
                ?->cardinal() ?? 0;
            $new_comment_id++;

            $cur->setIntField('comment_id', $new_comment_id);
            $cur->insert();

            if ($cur->intField('comment_status') === App::status()->comment()::PUBLISHED) {
                if ($cur->boolField('comment_trackback')) {
                    $count_t++;
                } else {
                    $count_c++;
                }
            }
        }

        if ($count_t > 0 || $count_c > 0) {
            $sql = new UpdateStatement();
            $sql
                ->reference($this->prefix . App::blog()::POST_TABLE_NAME)
                ->set([
                    'nb_comment = ' . $count_c,
                    'nb_trackback = ' . $count_t,
                ])
                ->where('post_id = ' . $new_post_id)
                ->update();
        }
    }

    /**
     * Pings import.
     *
     * @param   list<string>    $pings          The pinged URLs
     * @param   int             $new_post_id    The new post identifier
     * @param   string          $post_dt        The post date (WordPress does not keep pings date)
     */
    protected function importPings(array $pings, int $new_post_id, string $post_dt): void
    {
        $urls = [];
        foreach ($pings as $ping_url) {
            $url = Txt::cleanStr($ping_url);
            if ($url === '' || isset($urls[$url])) {
                continue;
            }

            $cur = $this->con->openCursor($this->prefix . App::trackback()::PING_TABLE_NAME);
            $cur->setIntField('post_id', $new_post_id);
            $cur->setStrField('ping_url', $url);
            $cur->setStrField('ping_dt', $post_dt);
            $cur->insert();

            $urls[$url] = true;
        }
    }
}
