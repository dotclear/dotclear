<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\themeEditor;

use Dotclear\App;
use Dotclear\Core\Frontend\Utility;
use Dotclear\Helper\File\Files;
use Dotclear\Helper\File\Path;
use Dotclear\Helper\Html\Form\Details;
use Dotclear\Helper\Html\Form\Li;
use Dotclear\Helper\Html\Form\Note;
use Dotclear\Helper\Html\Form\Strong;
use Dotclear\Helper\Html\Form\Summary;
use Dotclear\Helper\Html\Form\Ul;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Text;
use Dotclear\Module\ModuleDefine;
use Exception;

/**
 * @brief   The theme editor handler.
 * @ingroup themeEditor
 */
class ThemeEditor
{
    /**
     * Customized theme.
     */
    protected string $custom_theme = '';

    /**
     * Current theme.
     */
    protected string $user_theme;

    /**
     * Parent theme if any.
     */
    protected string $parent_theme = '';

    /**
     * Theme template set.
     */
    protected string $tplset_theme;

    /**
     * Parent theme name if any.
     */
    protected string $parent_name = '';

    /**
     * Theme template set name.
     */
    protected string $tplset_name;

    /**
     * Var root directory (real path)
     */
    protected string $var_root;

    /**
     * Edition in development mode or not
     *
     * If set to true, then the custom files will be ignored and the theme files will be editable
     */
    protected bool $dev_mode = false;

    /**
     * List of theme template files.
     *
     * @var     array<string,string>    $tpl
     */
    protected array $tpl;

    /**
     * List of theme CSS files.
     *
     * @var     array<string,string>    $css
     */
    protected array $css;

    /**
     * List of theme JS files.
     *
     * @var     array<string,string>    $js
     */
    protected array $js;

    /**
     * List of theme translation files.
     *
     * @var     array<string,string>    $po
     */
    protected array $po;

    /**
     * List of theme PHP files.
     *
     * @var     array<string,string>    $php
     */
    protected array $php;

    /**
     * Constructs a new instance.
     */
    public function __construct()
    {
        # --BEHAVIOR-- themeEditorDevMode -- bool -- since 2.36
        if (App::behavior()->callBehavior('themeEditorDevMode', $this->dev_mode) !== '') {
            $this->dev_mode = true;
        }

        $system_theme     = App::blog()->settings()->get('system')->getStr('theme', false);
        $user_theme_path  = Path::real(App::blog()->themesPath() . '/' . $system_theme);
        $this->user_theme = $user_theme_path !== false ? $user_theme_path : '';

        $this->tplset_theme = App::config()->dotclearRoot() . '/inc/public/' . Utility::TPL_ROOT . '/' . App::config()->defaultTplset();
        $this->tplset_name  = App::config()->defaultTplset();

        $parent_theme = is_string($parent_theme = App::themes()->moduleInfo($system_theme, 'parent')) ? $parent_theme : '';
        if ($parent_theme !== '') {
            $parent_theme_path  = Path::real(App::blog()->themesPath() . '/' . $parent_theme);
            $this->parent_theme = $parent_theme_path !== false ? $parent_theme_path : '';
            $this->parent_name  = $parent_theme;
        }

        $tplset = is_string($tplset = App::themes()->moduleInfo($system_theme, 'tplset')) ? $tplset : '';
        if ($tplset !== '') {
            $this->tplset_theme = App::config()->dotclearRoot() . '/inc/public/' . Utility::TPL_ROOT . '/' . $tplset;
            $this->tplset_name  = $tplset;
        }

        $this->var_root = Path::real(App::config()->varRoot(), false);
        if ($this->dev_mode) {
            // Development mode, overwrite theme files
            $this->custom_theme = $this->user_theme;
        } else {
            $this->custom_theme = $this->var_root . '/themes/' . App::blog()->id() . '/' . $system_theme;
            // Create var hierarchy if necessary
            if (!is_dir(dirname($this->custom_theme))) {
                Files::makeDir($this->custom_theme, true);
            }
        }

        $this->findTemplates();
        $this->findStyles();
        $this->findScripts();
        $this->findLocales();
        $this->findCodes();
    }

    /**
     * Return current development mode
     */
    public function devMode(): bool
    {
        return $this->dev_mode;
    }

    /**
     * Display a file list.
     *
     * @param   string  $type   The type of file
     * @param   string  $item   The item pattern
     */
    public function filesList(string $type, string $item = '%1$s'): string
    {
        $files = $this->getFilesFromType($type);

        if ($files === []) {
            return (new Note())
                ->text(__('No file'))
            ->render();
        }

        $tpl_custom   = []; // Files from customized theme
        $tpl_theme    = []; // Files from current theme
        $tpl_parent   = []; // Files from parent of current theme
        $tpl_template = []; // Files from template set used by current theme
        foreach ($files as $k => $v) {
            if (str_starts_with($v, $this->var_root)) {
                $tpl_custom[] = (new Li())
                    ->class('custom-file')
                    ->text(sprintf($item, $k, Html::escapeHTML($k)));
            } elseif (str_starts_with($v, $this->user_theme)) {
                $tpl_theme[] = (new Li())
                    ->class('default-file')
                    ->text(sprintf($item, $k, Html::escapeHTML($k)));
            } elseif ($this->parent_theme !== '' && str_starts_with($v, $this->parent_theme)) {
                $tpl_parent[] = (new Li())
                    ->class('parent-file')
                    ->text(sprintf($item, $k, Html::escapeHTML($k)));
            } else {
                $tpl_template[] = (new Li())
                    ->text(sprintf($item, $k, Html::escapeHTML($k)));
            }
        }

        $groups = [];
        if ($tpl_custom !== []) {
            $groups[] = (new Li())->class('group-file')
                ->text(__('Customized:'))
                ->items([
                    (new Ul())->items($tpl_custom),
                ]);
        }

        if ($tpl_theme !== []) {
            if ($tpl_custom === []) {
                $groups[] = (new Li())->class('group-file')
                    ->text(__('From theme:'))
                    ->items([
                        (new Ul())->items($tpl_theme),
                    ]);
            } else {
                $groups[] = (new Details())
                    ->summary(new Summary(__('From theme:')))
                    ->items([
                        (new Li())->class('group-file')->items([
                            (new Ul())->items($tpl_theme),
                        ]),
                    ]);
            }
        }

        if ($tpl_parent !== []) {
            $name     = (new Strong($this->parent_name))->render();
            $groups[] = (new Details())
                ->summary(new Summary(__('From parent:') . ' ' . $name))
                ->items([
                    (new Li())->class('group-file')->items([
                        (new Ul())->items($tpl_parent),
                    ]),
                ]);
        }

        if ($tpl_template !== []) {
            $name     = (new Strong($this->tplset_name))->render();
            $groups[] = (new Details())
                ->summary(new Summary(__('From template set:') . ' ' . $name))
                ->items([
                    (new Li())->class('group-file')->items([
                        (new Ul())->items($tpl_template),
                    ]),
                ]);
        }

        return (new Ul())
            ->items($groups)
        ->render();
    }

    /**
     * Gets the file content.
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     *
     * @throws  Exception
     *
     * @return  array{c: string|null, w: bool, type: string, f: string}   The file content.
     */
    public function getFileContent(string $type, string $filename): array
    {
        $files = $this->getFilesFromType($type);

        if (!isset($files[$filename])) {
            throw new Exception(__('File does not exist.'));
        }

        $pathname = $files[$filename];
        if (!is_readable($pathname)) {
            throw new Exception(sprintf(__('File %s is not readable.'), $filename));
        }

        $content = file_get_contents($pathname);
        if (is_string($content) && mb_strlen(Html::escapeHTML($content)) === 0) {
            // Try to cope with non UTF-8 encoding files
            $content = Text::toUTF8($content);
        }

        return [
            'c'    => $content === false ? null : $content,
            'w'    => $this->getDestinationFile($type, $filename) !== false,
            'type' => $type,
            'f'    => $filename,
        ];
    }

    /**
     * Writes a file.
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     * @param   string  $content    The content
     *
     * @throws  Exception
     */
    public function writeFile(string $type, string $filename, string $content): void
    {
        $files = $this->getFilesFromType($type);

        if (!isset($files[$filename])) {
            throw new Exception(__('File does not exist.'));
        }

        try {
            $dest = $this->getDestinationFile($type, $filename);

            if ($dest === false) {
                throw new Exception();
            }

            // Create sub folders if necessary
            if (!is_dir(dirname($dest))) {
                Files::makeDir(dirname($dest), true);
            }

            $fp = @fopen($dest, 'wb');
            if ($fp === false) {
                throw new Exception('tocatch');
            }

            $content = (string) preg_replace('/(\r?\n)/m', "\n", $content);
            $content = (string) preg_replace('/\r/m', "\n", $content);

            if ($content !== '' && !(bool) preg_match('/\\n$/D', $content)) {
                // The file is not empty and does not end with a newline, add it
                $content .= "\n";
            }

            fwrite($fp, $content);
            fclose($fp);

            if ($type === 'po') {
                // Build PHP file from PO
                App::lang()->generatePhpFileFromPo(dirname($dest) . DIRECTORY_SEPARATOR . basename($dest, '.po'), $this->license_block());
            }

            # --BEHAVIOR-- themeEditorWriteFile -- string, string
            App::behavior()->callBehavior('themeEditorWriteFile', $dest, $type);

            // Updating inner files list
            $this->updateFileInList($type, $filename, $dest);
        } catch (Exception $e) {
            throw new Exception(sprintf(__('Unable to write file %s. Please check your theme files and folders permissions.'), $filename), previous: $e);
        }
    }

    /**
     * Check if a file is deletable (in var only).
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     */
    public function deletableFile(string $type, string $filename): bool
    {
        if ($this->dev_mode) {
            // Only tpl files may be deleted
            return $type === 'tpl';
        }

        $files = $this->getFilesFromType($type);
        if (isset($files[$filename])) {
            $dest = $this->getDestinationFile($type, $filename);
            if ($dest !== false && (file_exists($dest) && is_writable($dest)) && str_starts_with($dest, $this->var_root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete a file (in var only).
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     *
     * @throws  Exception
     */
    public function deleteFile(string $type, string $filename): void
    {
        $files = $this->getFilesFromType($type);
        if (!isset($files[$filename])) {
            throw new Exception(__('File does not exist.'));
        }

        try {
            $dest = $this->getDestinationFile($type, $filename);
            if ($dest !== false) {
                // File exists and may be deleted
                unlink($dest);

                # --BEHAVIOR-- themeEditorDeleteFile -- string, string
                App::behavior()->callBehavior('themeEditorDeleteFile', $dest, $type);

                if ($type === 'po') {
                    // Remove also PHP file
                    $compiled = dirname($dest) . DIRECTORY_SEPARATOR . basename($dest, '.po') . '.lang.php';
                    if (file_exists($compiled)) {
                        unlink($compiled);
                    }
                }

                if (!$this->dev_mode) {
                    // Cleanup empty hierarchy (keeping main blog-id/theme-id structure)
                    $dest = substr(dirname($dest), strlen($this->custom_theme) + 1);
                    while (strlen($dest) > 1) {
                        $path = $this->custom_theme . DIRECTORY_SEPARATOR . $dest;
                        if (Files::isDeletable($path)) {
                            rmdir($path);
                            $dest = substr(dirname($path), strlen($this->custom_theme) + 1);
                        } else {
                            break;
                        }
                    }
                }

                // Updating template files list
                $this->findTemplates();
            }
        } catch (Exception $e) {
            throw new Exception(sprintf(__('Unable to delete file %s. Please check your theme files and folders permissions.'), $filename), previous: $e);
        }
    }

    /**
     * Gets the destination file.
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     */
    public function getDestinationFile(string $type, string $filename): false|string
    {
        if ($type === 'tpl') {
            $dest = $this->custom_theme . '/tpl/' . $filename;
        } elseif ($type === 'po') {
            $dest = $this->custom_theme . '/locales/' . $filename;
        } else {
            $dest = $this->custom_theme . '/' . $filename;
        }

        if (file_exists($dest) && is_writable($dest)) {
            return $dest;
        }

        if (is_writable(dirname($this->custom_theme))) {
            // Intermediate folders will be created if necessary
            return $dest;
        }

        return false;
    }

    /**
     * Gets the files list from type.
     *
     * @param   string  $type   The type
     *
     * @return  array<string,string>    The list.
     */
    protected function getFilesFromType(string $type): array
    {
        return match ($type) {
            'tpl'   => $this->tpl,
            'css'   => $this->css,
            'js'    => $this->js,
            'mjs'   => $this->js,
            'po'    => $this->po,
            'php'   => $this->php,
            default => [],
        };
    }

    /**
     * Update a file in a list.
     *
     * @param   string  $type       The type
     * @param   string  $filename   The file ID
     * @param   string  $pathname   The file
     */
    protected function updateFileInList(string $type, string $filename, string $pathname): void
    {
        switch ($type) {
            case 'tpl':
                $this->tpl[$filename] = $pathname;

                break;
            case 'css':
                $this->css[$filename] = $pathname;

                break;
            case 'js':
                $this->js[$filename] = $pathname;

                break;
            case 'po':
                $this->po[$filename] = $pathname;

                break;
            case 'php':
                $this->php[$filename] = $pathname;

                break;
            default:
                return;
        }
    }

    protected function isInDir(string $filename, string $dir, ?string $ext = null, string $prefix = ''): string
    {
        $list = $this->getFilesInDir($dir, $ext, $prefix);

        return $list !== [] && array_key_exists($filename, $list) ? $list[$filename] : '';
    }

    /**
     * Get the full path of the "parent" of a file, return '' if none
     *
     * @param  string $type     Type of file
     * @param  string $filename Filename
     */
    public function getParent(string $type, string $filename): string
    {
        switch ($type) {
            case 'tpl':
                if (!$this->dev_mode) {
                    // Look in theme folder
                    $path = $this->isInDir($filename, $this->user_theme . '/tpl');
                    if ($path !== '' && $this->tpl[$filename] !== $path) {
                        return $path;
                    }
                }

                if ($this->parent_theme !== '') {
                    // Look in parent theme
                    $path = $this->isInDir($filename, $this->parent_theme . '/tpl');
                    if ($path !== '' && $this->tpl[$filename] !== $path) {
                        return $path;
                    }
                }

                // Look in template set
                $path = $this->isInDir($filename, $this->tplset_theme);
                if ($path !== '' && $this->tpl[$filename] !== $path) {
                    return $path;
                }

                // Look in plugins
                foreach (App::plugins()->getDefines(['state' => ModuleDefine::STATE_ENABLED]) as $define) {
                    // Looking in Utility::TPL_ROOT and Utility::TPL_ROOT/tplset directory
                    $root = is_string($root = $define->get('root')) ? $root : '';
                    if ($root !== '') {
                        $path = $this->isInDir($filename, $root . '/' . Utility::TPL_ROOT . '/' . $this->tplset_name);
                        if ($path !== '' && $this->tpl[$filename] !== $path) {
                            return $path;
                        }

                        $path = $this->isInDir($filename, $root . '/' . Utility::TPL_ROOT);
                        if ($path !== '' && $this->tpl[$filename] !== $path) {
                            return $path;
                        }
                    }
                }

                break;

            case 'css':
                if (!$this->dev_mode) {
                    // Look in theme folder
                    $path = $this->isInDir($filename, $this->user_theme . '/css', 'css', 'css/');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme . '/style', 'css', 'style/');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme, 'css');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }
                }

                if ($this->parent_theme !== '') {
                    // Look in parent theme
                    $path = $this->isInDir($filename, $this->parent_theme . '/css', 'css', 'css/');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme . '/style', 'css', 'style/');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme, 'css');
                    if ($path !== '' && $this->css[$filename] !== $path) {
                        return $path;
                    }
                }

                break;

            case 'js':
                if (!$this->dev_mode) {
                    // Look in theme folder
                    $path = $this->isInDir($filename, $this->user_theme . '/js', 'mjs', 'js/');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme . '/js', 'js', 'js/');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme, 'mjs');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme, 'js');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }
                }

                if ($this->parent_theme !== '') {
                    // Look in parent theme
                    $path = $this->isInDir($filename, $this->parent_theme . '/js', 'mjs', 'js/');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme . '/js', 'js', 'js/');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme, 'mjs');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme, 'js');
                    if ($path !== '' && $this->js[$filename] !== $path) {
                        return $path;
                    }
                }

                break;

            case 'po':
                $langs = App::lang()->getISOcodes(true, true);
                foreach ($langs as $v) {
                    if (!$this->dev_mode) {
                        // Look in theme folder
                        $path = $this->isInDir($filename, $this->user_theme . '/locales/' . $v, 'po', $v . '/');
                        if ($path !== '' && $this->po[$filename] !== $path) {
                            return $path;
                        }
                    }

                    if ($this->parent_theme !== '') {
                        // Look in parent theme
                        $path = $this->isInDir($filename, $this->parent_theme . '/locales/' . $v, 'po', $v . '/');
                        if ($path !== '' && $this->po[$filename] !== $path) {
                            return $path;
                        }
                    }
                }

                break;

            case 'php':
                if (!$this->dev_mode) {
                    // Look in theme folder
                    $path = $this->isInDir($filename, $this->user_theme . '/src', 'php', 'src/');
                    if ($path !== '' && $this->php[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->user_theme . 'php');
                    if ($path !== '' && $this->php[$filename] !== $path) {
                        return $path;
                    }
                }

                if ($this->parent_theme !== '') {
                    // Look in parent theme
                    $path = $this->isInDir($filename, $this->parent_theme . '/src', 'php', 'src/');
                    if ($path !== '' && $this->php[$filename] !== $path) {
                        return $path;
                    }

                    $path = $this->isInDir($filename, $this->parent_theme . 'php');
                    if ($path !== '' && $this->php[$filename] !== $path) {
                        return $path;
                    }
                }

                break;

            default:
                return '';
        }

        return '';
    }

    /**
     * Get template files of theme.
     */
    protected function findTemplates(): void
    {
        $this->tpl = [
            ...$this->getFilesInDir($this->tplset_theme),
            ...($this->parent_theme !== '' ? $this->getFilesInDir($this->parent_theme . '/tpl') : []),
            ...$this->getFilesInDir($this->user_theme . '/tpl'),
        ];

        if (!$this->dev_mode) {
            $this->tpl = [
                ...$this->tpl,
                ...$this->getFilesInDir($this->custom_theme . '/tpl'),
            ];
        }

        # Then we look in Utility::TPL_ROOT plugins directory
        foreach (App::plugins()->getDefines(['state' => ModuleDefine::STATE_ENABLED]) as $define) {
            // Looking in Utility::TPL_ROOT and Utility::TPL_ROOT/tplset directory
            $root = is_string($root = $define->get('root')) ? $root : '';
            if ($root !== '') {
                $this->tpl = [
                    ...$this->getFilesInDir($root . '/' . Utility::TPL_ROOT),
                    ...$this->getFilesInDir($root . '/' . Utility::TPL_ROOT . '/' . $this->tplset_name),
                    ...$this->tpl,
                ];
            }
        }

        uksort($this->tpl, $this->sortFilesHelper(...));
    }

    /**
     * Get CSS files of theme.
     */
    protected function findStyles(): void
    {
        $this->css = [];

        if ($this->parent_theme !== '') {
            $this->css = [
                ...$this->css,
                // Parent theme
                ...$this->getFilesInDir($this->parent_theme, 'css'),
                ...$this->getFilesInDir($this->parent_theme . '/style', 'css', 'style/'),
                ...$this->getFilesInDir($this->parent_theme . '/css', 'css', 'css/'),
            ];
        }

        $this->css = [
            ...$this->css,
            // Current theme
            ...$this->getFilesInDir($this->user_theme, 'css'),
            ...$this->getFilesInDir($this->user_theme . '/style', 'css', 'style/'),
            ...$this->getFilesInDir($this->user_theme . '/css', 'css', 'css/'),
        ];

        if (!$this->dev_mode) {
            $this->css = [
                ...$this->css,
                // Custom theme
                ...$this->getFilesInDir($this->custom_theme, 'css'),
                ...$this->getFilesInDir($this->custom_theme . '/style', 'css', 'style/'),
                ...$this->getFilesInDir($this->custom_theme . '/css', 'css', 'css/'),
            ];
        }

        uksort($this->css, $this->sortFilesHelper(...));
    }

    /**
     * Get Javascript files of theme.
     */
    protected function findScripts(): void
    {
        $this->js = [];

        if ($this->parent_theme !== '') {
            $this->js = [
                ...$this->js,
                // Parent theme
                ...$this->getFilesInDir($this->parent_theme, 'js'),
                ...$this->getFilesInDir($this->parent_theme, 'mjs'),
                ...$this->getFilesInDir($this->parent_theme . '/js', 'js', 'js/'),
                ...$this->getFilesInDir($this->parent_theme . '/js', 'mjs', 'js/'),
            ];
        }

        $this->js = [
            ...$this->js,
            // Current theme
            ...$this->getFilesInDir($this->user_theme, 'js'),
            ...$this->getFilesInDir($this->user_theme, 'mjs'),
            ...$this->getFilesInDir($this->user_theme . '/js', 'js', 'js/'),
            ...$this->getFilesInDir($this->user_theme . '/js', 'mjs', 'js/'),
        ];

        if (!$this->dev_mode) {
            $this->js = [
                ...$this->js,
                // Custom theme
                ...$this->getFilesInDir($this->custom_theme, 'js'),
                ...$this->getFilesInDir($this->custom_theme, 'mjs'),
                ...$this->getFilesInDir($this->custom_theme . '/js', 'js', 'js/'),
                ...$this->getFilesInDir($this->custom_theme . '/js', 'mjs', 'js/'),
            ];
        }

        uksort($this->js, $this->sortFilesHelper(...));
    }

    /**
     * Get translations files of theme.
     */
    protected function findLocales(): void
    {
        $this->po = [];

        $langs = App::lang()->getISOcodes(true, true);
        foreach ($langs as $v) {
            if ($this->parent_theme !== '') {
                $this->po = [
                    ...$this->po,
                    // Parent theme
                    ...$this->getFilesInDir($this->parent_theme . '/locales/' . $v, 'po', $v . '/'),
                ];
            }

            $this->po = [
                ...$this->po,
                // Current theme
                ...$this->getFilesInDir($this->user_theme . '/locales/' . $v, 'po', $v . '/'),
            ];

            if (!$this->dev_mode) {
                $this->po = [
                    ...$this->po,
                    // Custom theme
                    ...$this->getFilesInDir($this->custom_theme . '/locales/' . $v, 'po', $v . '/'),
                ];
            }
        }

        uksort($this->po, $this->sortFilesHelper(...));
    }

    /**
     * Get PHP files of theme.
     */
    protected function findCodes(): void
    {
        $this->php = [];

        if ($this->parent_theme !== '') {
            $this->php = [
                ...$this->php,
                // Parent theme
                ...$this->getFilesInDir($this->parent_theme, 'php'),
                ...$this->getFilesInDir($this->parent_theme . '/src', 'php', 'src/'),
            ];
        }

        $this->php = [
            ...$this->php,
            // Current theme
            ...$this->getFilesInDir($this->user_theme, 'php'),
            ...$this->getFilesInDir($this->user_theme . '/src', 'php', 'src/'),
        ];

        if (!$this->dev_mode) {
            $this->php = [
                ...$this->php,
                // Custom theme
                ...$this->getFilesInDir($this->custom_theme, 'php'),
                ...$this->getFilesInDir($this->custom_theme . '/src', 'php', 'src/'),
            ];
        }

        uksort($this->php, $this->sortFilesHelper(...));
    }

    /**
     * Stack files sorting helper.
     *
     * Sort by file extension first, then by file name
     *
     * @param   string  $a  1st file
     * @param   string  $b  2nd file
     */
    protected function sortFilesHelper(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }

        return strcmp(Files::getExtension($a) . '.' . $a, Files::getExtension($b) . '.' . $b);
    }

    /**
     * Gets the files in dir.
     *
     * @param   string          $dir        The dir
     * @param   null|string     $ext        The search extension
     * @param   string          $prefix     The key prefix
     * @param   null|string     $model      The model
     *
     * @return  array<string,string>    The files in dir.
     */
    protected function getFilesInDir(string $dir, ?string $ext = null, string $prefix = '', ?string $model = null): array
    {
        $dir = Path::real($dir);
        if ($dir === false || !is_dir($dir) || !is_readable($dir)) {
            return [];
        }

        $res = [];

        $d = dir($dir);
        if ($d !== false) {
            while (($file = $d->read()) !== false) {
                if (is_file($dir . '/' . $file)
                    && !(bool) preg_match('/^\./', $file)
                    && (empty($ext) || (bool) preg_match('/\.' . preg_quote($ext, '/') . '$/i', $file))
                    && (empty($model) || (bool) preg_match('/^' . preg_quote($model, '/') . '$/i', $file))
                ) {
                    $extension     = Files::getExtension($file);
                    $minified_base = substr($file, 0, strlen($file) - strlen($extension) - 1);
                    // Check if it is not a minified one (which will be ignored)
                    if (Files::getExtension($minified_base) !== 'min') {
                        $res[$prefix . $file] = $dir . '/' . $file;
                    }
                }
            }
        }

        return $res;
    }

    private function license_block(): string
    {
        // Tricky code to avoid xgettext bug on indented end heredoc identifier (see https://savannah.gnu.org/bugs/?62158)
        // Warning: don't use <<< if there is some __() l10n calls after as xgettext will not find them
        return <<<EOF
            /**
             * @package Dotclear
             *
             * @copyright Olivier Meunier & Association Dotclear
             * @copyright AGPL-3.0
             */
            EOF;
    }
}
