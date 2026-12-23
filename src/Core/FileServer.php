<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Core;

use Dotclear\Helper\File\Files;
use Dotclear\Helper\File\Path;
use Dotclear\Helper\Network\Http;
use Dotclear\Interface\Core\FileServerInterface;
use Throwable;

/**
 * @brief   The helper to serve file.
 *
 * This class checks request URI to find pf, tf and vf queries and serve related file.
 * It is limited as it is loaded before any utility to speed up requests.
 * Warning: Frontend URLs are not defined nor the context (Backend, Frontend, …).
 *
 * @since   2.27
 */
class FileServer implements FileServerInterface
{
    /**
     * Default cache ttl (one week).
     */
    public static int $cache_ttl = 604800;

    /**
     * Debug mode.
     */
    protected bool $debug = false;

    /**
     * The type of resource to find
     */
    protected string $type = '';

    /**
     * The resource to find.
     */
    protected string $resource = '';

    /**
     * The file extension.
     */
    protected string $extension = '';

    /**
     * The file.
     */
    protected ?string $file = null;

    public function __construct(
        protected Core $core
    ) {
        if (!empty($_GET['pf']) && is_string($_GET['pf'])) {
            $this->serve('plugin', $_GET['pf']);
        } elseif (!empty($_GET['vf']) && is_string($_GET['vf'])) {
            $this->serve('var', $_GET['vf']);
        } elseif (!empty($_GET['tf']) && is_string($_GET['tf'])) {
            $this->serve('theme', $_GET['tf']);
        }
    }

    /**
     * Search and serve file.
     *
     * @param   string  $type       The resource type
     * @param   string  $resource   The resource path
     */
    protected function serve(string $type, string $resource): void
    {
        $this->debug     = $this->core->config()->debugMode() || $this->core->config()->devMode();
        $this->type      = $type;
        $this->resource  = Path::clean($resource);
        $this->extension = Files::getExtension($this->resource);

        $this->checkEnv();

        match ($this->type) {
            'plugin' => $this->findPluginFile(),
            'theme'  => $this->findThemeFile(),
            'core'   => $this->findCoreFile(),
            'var'    => $this->findVarFile(),
            default  => '',
        };

        $this->readFile();
    }

    /**
     * Check environment requirements.
     */
    protected function checkEnv(): void
    {
        if ($this->resource === '') {
            self::p403();
        }

        if (str_contains($this->resource, '..')) {
            self::p403();
        }

        // $_GET['process'] : App process, but don't care of value
        if (isset($_GET['process'])) {
            unset($_GET['process']);
        }

        // $_GET['v'] : version in url to bypass cache in case of dotclear upgrade or in dev mode
        // but don't care of value
        if (isset($_GET['v'])) {
            unset($_GET['v']);
        }

        // $_GET['t'] : parameter given by CKEditor, but don't care of value
        if (isset($_GET['t'])) {
            unset($_GET['t']);
        }

        // $_GET['theme'] : theme in url to bypass cache parameter given by theme's resources loading
        if (isset($_GET['theme'])) {
            unset($_GET['theme']);
        }

        // Only one parameter is allowed in URL vf=, tf=, pf=
        if (count($_GET) > 1) {
            self::p403();
        }

        unset($_GET['pf'], $_GET['vf'], $_GET['tf']);

        if (!in_array($this->extension, self::DEFAULT_EXTENSIONS, true)) {
            self::p404();
        }
    }

    /**
     * Find file in plugins.
     */
    protected function findPluginFile(): void
    {
        $paths = array_reverse(explode(PATH_SEPARATOR, $this->core->config()->pluginsRoot()));

        foreach ($paths as $path) {
            $file = Path::real($path . DIRECTORY_SEPARATOR . $this->resource);

            if ($file !== false && $this->setFile($file)) {
                return;
            }
        }

        // not in modules, try in core
        $this->findCoreFile();
    }

    /**
     * Find file in theme.
     */
    protected function findThemeFile(): void
    {
        $paths = [];

        // Emulate public prepend
        $this->core->task()->addContext('FRONTEND');
        $this->core->frontend();

        // Get blog ID defined in index.php of blog (Frontend context)
        $blog_id = $this->core->config()->blogId();
        if ($blog_id === '') {
            // Get blog ID currently defined if any (whatever is the context)
            $blog_id = $this->core->blog()->id();
            if ($blog_id === '') {
                $this->core->session()->start();
                if ($this->core->auth()->sessionExists() && $this->core->auth()->checkSession()) {
                    // Try to get currently selected blog from session (Backend context)
                    $sess_blog_id = is_string($sess_blog_id = $this->core->session()->get('sess_blog_id')) ? $sess_blog_id : '';
                    if ($sess_blog_id !== '') {
                        if ($this->core->auth()->getPermissions($sess_blog_id) !== false) {
                            $blog_id = $sess_blog_id;
                        }
                    } else {
                        $user_default_blog = is_string($user_default_blog = $this->core->auth()->getInfo('user_default_blog')) ? $user_default_blog : null;
                        if ($user_default_blog === null || $user_default_blog !== '') {
                            // If no default blog (null) or a default one
                            $user_blog = $this->core->auth()->findUserBlog($user_default_blog, false);
                            if ($user_blog !== false) {
                                // Finally get default blog for currently authenticated user
                                $blog_id = $user_blog;
                            }
                        }
                    }
                }
            }
        }

        if ($blog_id !== '') {
            // Load blog
            $this->core->blog()->loadFromBlog($blog_id);

            // Load plugins as they could hack theme files
            try {
                $this->core->plugins()->loadModules($this->core->config()->pluginsRoot(), 'public', $this->core->lang()->getLang());
            } catch (Throwable $e) {
                if ($this->debug) {
                    throw $e;
                }
            }

            // Load themes to know the parent of the current one
            $this->core->themes()->loadModules($this->core->blog()->themesPath());

            $theme = $this->core->blog()->settings()->get('system')->getStr('theme', false);
            if ($theme === '' || !$this->core->themes()->moduleExists($theme)) {
                // Theme not found, use default one as done in Frontend
                $theme = $this->core->config()->defaultTheme();
            }

            if ($theme !== '') {
                // Get current theme path
                $dir_theme = Path::real($this->core->blog()->themesPath() . DIRECTORY_SEPARATOR . $theme);
                if ($dir_theme !== false) {
                    $paths[] = $dir_theme;

                    // Get current parent theme path if any
                    $parent_theme = is_string($parent_theme = $this->core->themes()->moduleInfo($theme, 'parent')) ? $parent_theme : null;
                    $parent_theme = $parent_theme === '' ? null : $parent_theme;
                    if ($parent_theme !== null) {
                        $dir_parent_theme = Path::real($this->core->blog()->themesPath() . DIRECTORY_SEPARATOR . $parent_theme);
                        if ($dir_parent_theme !== false) {
                            $paths[] = $dir_parent_theme;
                        }
                    }

                    // Check if there is a overloaded path for current theme
                    $custom_theme = Path::real($this->core->config()->varRoot() . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . $blog_id . DIRECTORY_SEPARATOR . $theme);

                    if ($custom_theme !== false) {
                        // Set custom path at first (custom > theme > parent > core)
                        array_unshift($paths, $custom_theme);
                    }
                }
            }
        }

        $resource = (str_starts_with($this->resource, DIRECTORY_SEPARATOR) ? '' : DIRECTORY_SEPARATOR) . $this->resource;
        foreach ($paths as $path) {
            $file = Path::real($path . $resource);
            if ($file !== false && $this->setFile($file)) {
                return;
            }
        }

        // not in theme, try in core
        $this->findCoreFile();
    }

    /**
     * Find file in core.
     */
    protected function findCoreFile(): void
    {
        foreach (self::DEFAULT_CORE_LIMITS as $folder) {
            if ($this->setFile(implode(DIRECTORY_SEPARATOR, [$this->core->config()->dotclearRoot(), 'inc', $folder, $this->resource]))) {
                break;
            }
        }
    }

    /**
     * Find file in var.
     */
    protected function findVarFile(): void
    {
        $file = Path::real($this->core->config()->varRoot() . DIRECTORY_SEPARATOR . $this->resource);

        if ($file !== false) {
            $this->setFile($file);
        }
    }

    /**
     * Find minified correponding file.
     */
    protected function findMinified(): void
    {
        // For JS and CSS, look if a minified version exists
        if (!is_null($this->file) && !$this->debug && in_array($this->extension, self::DEFAULT_MINIFIED, true)) {
            $minified_base = substr($this->file, 0, strlen($this->file) - strlen($this->extension) - 1);
            if (Files::getExtension($minified_base) !== 'min') {
                $this->setFile($minified_base . '.min.' . $this->extension);
            }
        }
    }

    /**
     * Check and set file.
     *
     * @param   string  $file   The file
     *
     * @return  bool    True if it is a readebale file.
     */
    protected function setFile(string $file): bool
    {
        if (is_file($file) && is_readable($file)) {
            $this->file = $file;

            return true;
        }

        return false;
    }

    /**
     * Output file.
     *
     * This return a 404 on error.
     */
    protected function readFile(): void
    {
        if ($this->file === null || $this->file === '') {
            self::p404();
        }

        $this->findMinified();

        // serve file
        if ($this->debug && in_array($this->extension, self::DEFAULT_NOCACHE, true)
            || $this->core->cache()->isAvoidCache()
        ) {
            Http::$cache_max_age = 0;
        } else {
            Http::$cache_max_age = self::$cache_ttl;

            $mod_files = [
                $this->file ?? '',
                ...get_included_files(),
            ];
            Http::cache($mod_files);
        }

        header('Content-Type: ' . Files::getMimeType((string) $this->file));
        readfile((string) $this->file);
        dotclear_exit();
    }

    /**
     * Ouput a HTTP 404.
     */
    protected static function p404(): void
    {
        header('Content-Type: text/plain');
        Http::head(404, 'Not Found');
        dotclear_exit();
    }

    /**
     * Ouput a HTTP 403.
     */
    protected static function p403(): void
    {
        header('Content-Type: text/plain');
        Http::head(403, 'Forbidden');
        dotclear_exit();
    }
}
