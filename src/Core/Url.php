<?php

/**
 * @package Dotclear
 * @subpackage Frontend
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Core;

use ArrayObject;
use Dotclear\App;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Network\Http;
use Dotclear\Helper\Network\UrlHandler;
use Dotclear\Helper\Text;
use Dotclear\Interface\Core\UrlInterface;
use Exception;

/**
 * URL Handler for public urls
 */
class Url extends UrlHandler implements UrlInterface
{
    /**
     * Entry preview key lifetime, in seconds.
     *
     * @since   2.41
     *
     * @var     int     PREVIEW_KEY_TTL
     */
    public const PREVIEW_KEY_TTL = 86400;

    /**
     * URI arguments (depends on URL representation)
     */
    public ?string $args = null;

    /**
     * Constructs a new instance.
     *
     * Set up default Dotclear URLs.
     *
     * @param   Core    $core   The core container
     */
    public function __construct(
        protected Core $core
    ) {
        $this->registerDefault(self::home(...));

        $this->registerError(self::default404(...));

        $this->register('lang', '', '^([a-zA-Z]{2}(?:-[a-z]{2})?(?:/page/[0-9]+)?)$', self::lang(...));
        $this->register('posts', 'posts', '^posts(/.+)?$', self::home(...));
        $this->register('post', 'post', '^post/(.+)$', self::post(...));
        $this->register('preview', 'preview', '^preview/(.+)$', self::preview(...));
        $this->register('category', 'category', '^category/(.+)$', self::category(...));
        $this->register('archive', 'archive', '^archive(/.+)?$', self::archive(...));

        $this->register('feed', 'feed', '^feed/(.+)$', self::feed(...));
        $this->register('trackback', 'trackback', '^trackback/(.+)$', self::trackback(...));
        $this->register('webmention', 'webmention', '^webmention(/.+)?$', self::webmention(...));
        $this->register('xmlrpc', 'xmlrpc', '^xmlrpc/(.+)$', self::xmlrpc(...));

        $this->register('wp-admin', 'wp-admin', '^wp-admin(?:/(.+))?$', self::wpfaker(...));
        $this->register('wp-login', 'wp-login', '^wp-login.php(?:/(.+))?$', self::wpfaker(...));
    }

    /**
     * Gets the home type set for the blog.
     *
     * @return     string  The home type (static or default)
     */
    public function getHomeType(): string
    {
        return $this->core->blog()->settings()->get('system')->getBool('static_home', false) ? 'static' : 'default';
    }

    /**
     * Determines whether the specified type is blog home page.
     *
     * @param      string  $type   The type
     *
     * @return     bool    True if the specified type is home, False otherwise.
     */
    public function isHome(string $type): bool
    {
        return $type === $this->getHomeType();
    }

    /**
     * Gets the URL for a specified type.
     *
     * @param      string  $type   The type
     * @param      string  $value  The value
     */
    public function getURLFor(string $type, string $value = ''): string
    {
        # --BEHAVIOR-- publicGetURLFor -- string, string
        $url = $this->core->behavior()->callBehavior('publicGetURLFor', $type, $value);
        if ($url === '') {
            $url = $this->getBase($type);
            if ($value !== '') {
                if ($url !== '') {
                    $url .= '/';
                }

                $url .= $value;
            }
        }

        return $url;
    }

    /**
     * Register an URL handler
     *
     * @param      string           $type            The type
     * @param      string           $url             The url
     * @param      string           $representation  The representation
     * @param      callable         $handler         The handler
     */
    public function register(string $type, string $url, string $representation, callable $handler): void
    {
        $url_handler = new ArrayObject([$type, $url, $representation, $handler]);
        # --BEHAVIOR-- publicRegisterURL -- ArrayObject
        $this->core->behavior()->callBehavior('publicRegisterURL', $url_handler);

        if (is_string($url_handler[0]) && is_string($url_handler[1]) && is_string($url_handler[2]) && is_callable($url_handler[3])) {
            parent::register($url_handler[0], $url_handler[1], $url_handler[2], $url_handler[3]);
        }
    }

    /**
     * Create an entry preview key for current user.
     *
     * The key is bound to the user, the blog and the entry URL,
     * expires (see PREVIEW_KEY_TTL) and is revoked on user password change.
     *
     * @since   2.41
     *
     * @param   string  $post_url   The entry URL (post_url field)
     *
     * @return  string  The key to use in preview URL
     */
    public function getPreviewKey(string $post_url): string
    {
        $expires = time() + static::PREVIEW_KEY_TTL;

        return $expires . '-' . $this->hashPreviewKey($this->core->auth()->userID(), $post_url, $expires);
    }

    /**
     * Check an entry preview key.
     *
     * On success, the user is loaded in App::auth().
     *
     * @since   2.41
     *
     * @param   string  $user_id    The user ID
     * @param   string  $post_url   The entry URL
     * @param   string  $key        The preview key
     */
    public function checkPreviewKey(string $user_id, string $post_url, #[\SensitiveParameter] string $key): bool
    {
        if (
            !(bool) preg_match('/^([0-9]+)-([0-9a-f]{64})$/', $key, $m)
            || (int) $m[1] < time()
            || !$this->core->auth()->checkUser($user_id)
        ) {
            return false;
        }

        return hash_equals($this->hashPreviewKey($user_id, $post_url, (int) $m[1]), $m[2]);
    }

    /**
     * Compute an entry preview key hash.
     *
     * User must be loaded in App::auth().
     *
     * @param   string  $user_id    The user ID
     * @param   string  $post_url   The entry URL
     * @param   int     $expires    The key expiration timestamp
     */
    protected function hashPreviewKey(string $user_id, string $post_url, int $expires): string
    {
        $user_pwd = $this->core->auth()->getInfo('user_pwd');

        return hash_hmac('sha256', implode("\n", [
            'preview',
            $user_id,
            $this->core->blog()->id(),
            rawurldecode($post_url),
            (string) $expires,
            is_string($user_pwd) ? $user_pwd : '',
        ]), $this->core->config()->masterKey());
    }

    /**
     * Throws a 404 (page not found) exception
     *
     * @throws     Exception
     */
    public static function p404(): never
    {
        throw new Exception('Page not found', 404);
    }

    /**
     * Gets the page number from URI arguments.
     *
     * @param      mixed     $args   The arguments
     *
     * @return     false|positive-int  The positive page number (>= 1) or false.
     */
    public static function getPageNumber(mixed &$args): false|int
    {
        if (is_string($args) && (bool) preg_match('#(^|/)page/(\d+)$#', $args, $m)) {
            $n = (int) $m[2];
            if ($n > 0) {
                $args = preg_replace('#(^|/)page/(\d+)$#', '', $args);

                return $n;
            }
        }

        return false;
    }

    /**
     * Serve a page using a template file
     *
     * @param      string     $tpl_name           The template file
     * @param      string     $content_type  The content type
     * @param      bool       $http_cache    The http cache
     * @param      bool       $http_etag     The http etag
     *
     * @throws     Exception
     */
    public static function serveDocument(string $tpl_name, string $content_type = 'text/html', bool $http_cache = true, bool $http_etag = true): void
    {
        App::frontend()->context()->nb_entry_per_page   ??= App::blog()->settings()->get('system')->getInt('nb_post_per_page');
        App::frontend()->context()->nb_entry_first_page ??= App::frontend()->context()->nb_entry_per_page;

        $tpl_file = App::frontend()->template()->getFilePath($tpl_name);

        if ($tpl_file === false) {
            throw new Exception('Unable to find template ');
        }

        App::frontend()->context()->current_tpl  = $tpl_name;
        App::frontend()->context()->content_type = $content_type;
        App::frontend()->context()->http_cache   = $http_cache;
        App::frontend()->context()->http_etag    = $http_etag;

        # --BEHAVIOR-- urlHandlerBeforeGetData -- Ctx
        App::behavior()->callBehavior('urlHandlerBeforeGetData', App::frontend()->context());

        if (App::frontend()->context()->http_cache) {
            App::cache()->addFile($tpl_file);
            Http::cache(App::cache()->getFiles(), App::cache()->getTimes());
        }

        header('Content-Type: ' . App::frontend()->context()->content_type . '; charset=UTF-8');

        // Additional headers
        $headers = new ArrayObject();
        if (App::blog()->settings()->get('system')->getBool('prevents_clickjacking', false)) {
            // Prevents Clickjacking as far as possible
            $header       = 'X-Frame-Options: SAMEORIGIN';
            $xframeoption = App::frontend()->context()->exists('xframeoption') && is_string($xframeoption = App::frontend()->context()->xframeoption) ? $xframeoption : '';
            if ($xframeoption !== '') {
                $url = parse_url($xframeoption);
                if (is_array($url) && isset($url['scheme']) && isset($url['host'])) {
                    $header = sprintf(
                        'Content-Security-Policy: frame-ancestors \'self\' %s',
                        $url['scheme'] . '://' . $url['host']
                    );
                }
            }

            $headers->append($header);
        }

        # --BEHAVIOR-- urlHandlerServeDocumentHeaders -- ArrayObject
        App::behavior()->callBehavior('urlHandlerServeDocumentHeaders', $headers);

        // Send additional headers if any
        foreach ($headers as $header) {
            header($header);
        }

        $result = new ArrayObject([
            'content'      => App::frontend()->template()->getData(App::frontend()->context()->current_tpl),
            'content_type' => App::frontend()->context()->content_type,
            'tpl'          => App::frontend()->context()->current_tpl,
            'blogupddt'    => App::blog()->upddt(),
            'headers'      => headers_list(),
        ]);

        # --BEHAVIOR-- urlHandlerServeDocument -- ArrayObject
        App::behavior()->callBehavior('urlHandlerServeDocument', $result);

        if (App::frontend()->context()->http_cache && App::frontend()->context()->http_etag) {
            $etag = [];
            if (is_string($result['content'])) {
                $etag[] = $result['content'];
            }

            $etag[] = Http::getSelfURI();

            Http::etag(...$etag);
        }

        if (is_string($result['content'])) {
            echo $result['content'];
        }
    }

    /**
     * Gets the appropriate page based on requested URI.
     */
    public function getDocument(): void
    {
        $type = '';
        $part = '';

        if ($this->mode === 'path_info') {
            $path_info = isset($_SERVER['PATH_INFO']) && is_string($path_info = $_SERVER['PATH_INFO']) ? $path_info : '';
            if ($path_info !== '') {
                $part = substr($path_info, 1);
            }
        } else {
            $query_string = $this->parseQueryString();

            # Recreates some _GET and _REQUEST pairs
            if ($query_string !== []) {
                $keys = array_keys($_GET);
                foreach ($keys as $key) {
                    if (isset($_REQUEST[$key])) {
                        unset($_REQUEST[$key]);
                    }
                }

                $_GET     = $query_string;
                $_REQUEST = array_merge($query_string, $_REQUEST);

                foreach ($query_string as $parameter => $value) {
                    if ($value === null) {
                        $part = $parameter;
                        unset($_GET[$parameter], $_REQUEST[$parameter]);
                    }

                    // Cope only with 1st pair (key => value) of $query_string
                    break;
                }
            }
        }

        $_SERVER['URL_REQUEST_PART'] = $part;

        // Determine URI type and optional arguments
        $this->getArgs($part, $type, $this->args);

        # --BEHAVIOR-- urlHandlerGetArgsDocument -- Urlhandler
        $this->core->behavior()->callBehavior('urlHandlerGetArgsDocument', $this);

        if ($type === '' || $type === null) {
            $this->setType($this->getHomeType());
            $this->callDefaultHandler($this->args);
        } else {
            $this->setType($type);
            $this->callHandler($type, $this->args);
        }
    }

    /**
     * Output 404 (not found) page
     *
     * @param      null|string  $args   The arguments
     * @param      string       $type   The type
     * @param      Exception    $e      The exception
     */
    public static function default404(?string $args, string $type, Exception $e): void
    {
        if ($e->getCode() !== 404) {
            throw $e;
        }

        header('Content-Type: text/html; charset=UTF-8');
        Http::head(404, 'Not Found');

        App::url()->setType('404');
        App::frontend()->context()->current_tpl  = '404.html';
        App::frontend()->context()->content_type = 'text/html';

        echo App::frontend()->template()->getData(App::frontend()->context()->current_tpl);

        # --BEHAVIOR-- publicAfterDocument --
        App::behavior()->callBehavior('publicAfterDocumentV2');
        dotclear_exit();
    }

    /**
     * Output the Home page (last posts, paginated)
     *
     * @param      null|string  $args   The arguments
     */
    public static function home(?string $args): void
    {
        // Page number may have been set by self::lang() which ends with a call to self::home(null)
        $page_number = !empty($args) ? self::getPageNumber($args) : App::frontend()->getPageNumber();

        if (!empty($args) && $page_number === false) {
            // Then specified URL went unrecognized by all URL handlers and
            // defaults to the home page, but is not a page number.
            self::p404();
        } else {
            App::url()->setType('default');
            if ((bool) $page_number) {
                App::frontend()->setPageNumber($page_number);
                if ($page_number > 1) {
                    App::url()->setType('default-page');
                }
            }

            if (empty($_GET['q'])) {
                if (App::blog()->settings()->get('system')->getInt('nb_post_for_home') !== null) {
                    App::frontend()->context()->nb_entry_first_page = App::blog()->settings()->get('system')->getInt('nb_post_for_home');
                }

                self::serveDocument('home.html');
                App::blog()->publishScheduledEntries();
            } else {
                self::search();
            }
        }
    }

    /**
     * Output the Static home page
     *
     * @param      null|string  $args   The arguments
     */
    public static function static_home(?string $args): void
    {
        App::url()->setType('static');

        if (empty($_GET['q'])) {
            // Page number may have been set by self::lang() which ends with a call to self::home(null)
            $page_number = !empty($args) ? self::getPageNumber($args) : App::frontend()->getPageNumber();

            if (!empty($args) && ($page_number === false || $page_number === 0)) {
                // Then specified URL went unrecognized by all URL handlers and
                // defaults to the home page, but is not a page number.
                self::p404();
            } else {
                self::serveDocument('static.html');
                App::blog()->publishScheduledEntries();
            }
        } else {
            if (!empty($args)) {
                $page_number = self::getPageNumber($args);
                if ($page_number !== false) {
                    App::frontend()->setPageNumber($page_number);
                }
            }

            self::search();
        }
    }

    /**
     * Output the Search page (found posts, paginated)
     *
     * Note: This handler is not called directly by the URL handler,
     *       but if necessary by one of them, so no need to set page number here.
     */
    public static function search(): void
    {
        if (App::blog()->settings()->get('system')->getBool('no_search', false)) {
            // Search is disabled for this blog.
            self::p404();
        } else {
            App::url()->setType('search');

            $q = isset($_GET['q']) && is_string($q = $_GET['q']) ? $q : '';

            App::frontend()->search = Html::escapeHTML(rawurldecode($q));
            if (App::frontend()->search !== '') {
                /**
                 * @var ArrayObject<string, mixed>
                 */
                $params = new ArrayObject(['search' => App::frontend()->search]);
                # --BEHAVIOR-- publicBeforeSearchCount -- ArrayObject
                App::behavior()->callBehavior('publicBeforeSearchCount', $params);
                App::frontend()->search_count = App::blog()->getPosts($params, true)->cardinal();
            }

            self::serveDocument('search.html');
        }
    }

    /**
     * Output the Home page (last posts, paginated) for a specified language
     *
     * @param      null|string  $args   The arguments
     */
    public static function lang(?string $args): void
    {
        $page_number = self::getPageNumber($args);
        /**
         * @var ArrayObject<string, mixed>
         */
        $params = new ArrayObject(
            [
                'lang' => $args,
            ]
        );
        # --BEHAVIOR-- publicLangBeforeGetLangs -- ArrayObject, string|null
        App::behavior()->callBehavior('publicLangBeforeGetLangs', $params, $args);
        App::frontend()->context()->langs = App::blog()->getLangs($params);

        if (App::frontend()->context()->langs->isEmpty()) {
            # The specified language does not exist.
            self::p404();
        } else {
            if ($page_number !== false) {
                App::frontend()->setPageNumber($page_number);
            }

            App::frontend()->context()->cur_lang = $args;
            self::home(null);
        }
    }

    /**
     * Output the Category page (last posts of category, paginated)
     *
     * @param      null|string  $args   The arguments
     */
    public static function category(?string $args): void
    {
        $page_number = self::getPageNumber($args);

        if (empty($args) && $page_number === false) {
            // No category was specified.
            self::p404();
        } else {
            if ($page_number !== false) {
                App::frontend()->setPageNumber($page_number);
            }

            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'cat_url'       => $args,
                    'post_type'     => 'post',
                    'without_empty' => false,
                ]
            );
            # --BEHAVIOR-- publicCategoryBeforeGetCategories -- ArrayObject, string|null
            App::behavior()->callBehavior('publicCategoryBeforeGetCategories', $params, $args);
            App::frontend()->context()->categories = App::blog()->getCategories($params);

            if (App::frontend()->context()->categories->isEmpty()) {
                // The specified category does no exist.
                self::p404();
            } else {
                self::serveDocument('category.html');
            }
        }
    }

    /**
     * Output the Archive page
     *
     * @param      null|string  $args   The arguments
     */
    public static function archive(?string $args): void
    {
        // Nothing or year and month
        if (empty($args)) {
            self::serveDocument('archive.html');
        } elseif ((bool) preg_match('|^/(\d{4})/(\d{2})$|', $args, $m)) {
            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'year'  => $m[1],
                    'month' => $m[2],
                    'type'  => 'month',
                ]
            );
            # --BEHAVIOR-- publicArchiveBeforeGetDates -- ArrayObject, string|null
            App::behavior()->callBehavior('publicArchiveBeforeGetDates', $params, $args);
            App::frontend()->context()->archives = App::blog()->getDates($params);

            if (App::frontend()->context()->archives->isEmpty()) {
                // There is no entries for the specified month.
                self::p404();
            } else {
                self::serveDocument('archive_month.html');
            }
        } else {
            // The specified URL is not a month.
            self::p404();
        }
    }

    /**
     * Output the Post page
     *
     * @param      null|string  $args   The arguments
     */
    public static function post(?string $args): void
    {
        if (empty($args)) {
            // No entry was specified.
            self::p404();
        } else {
            App::blog()->withoutPassword(false);

            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'post_url' => $args,
                ]
            );
            # --BEHAVIOR-- publicPostBeforeGetPosts -- ArrayObject, string|null
            App::behavior()->callBehavior('publicPostBeforeGetPosts', $params, $args);
            App::frontend()->context()->posts = App::blog()->getPosts($params);

            $init_preview = [
                'content'    => '',
                'rawcontent' => '',
                'name'       => '',
                'mail'       => '',
                'site'       => '',
                'preview'    => false,
                'remember'   => false,
            ];
            App::frontend()->context()->comment_preview = new ArrayObject($init_preview);

            App::blog()->withoutPassword(true);

            if (App::frontend()->context()->posts->isEmpty()) {
                // The specified entry does not exist.
                self::p404();
            } else {
                $post_id       = App::frontend()->context()->posts->intField('post_id');
                $post_password = App::frontend()->context()->posts->strField('post_password');

                // Password protected entry
                if ($post_password !== '' && !(bool) App::frontend()->context()->preview) {
                    // Get passwords cookie
                    if (isset($_COOKIE['dc_passwd']) && is_string($_COOKIE['dc_passwd'])) {
                        $pwd_cookie = json_decode($_COOKIE['dc_passwd'], null, 512, JSON_THROW_ON_ERROR);
                        $pwd_cookie = $pwd_cookie === null ? [] : (array) $pwd_cookie;
                    } else {
                        $pwd_cookie = [];
                    }

                    // Check for match
                    //
                    // Note: We must prefix post_id key with '#'' in pwd_cookie array in order to avoid integer conversion
                    // because MyArray["12345"] is treated as MyArray[12345] by PHP

                    if ((!empty($_POST['password']) && is_string($_POST['password']) && $_POST['password'] === $post_password)
                        || (isset($pwd_cookie['#' . $post_id]) && $pwd_cookie['#' . $post_id] === $post_password)
                    ) {
                        $pwd_cookie['#' . $post_id] = $post_password;
                        setcookie('dc_passwd', json_encode($pwd_cookie, JSON_THROW_ON_ERROR), ['expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                    } else {
                        self::serveDocument('password-form.html', 'text/html', false);

                        return;
                    }
                }

                $post_comment = isset($_POST['c_name']) && isset($_POST['c_mail']) && isset($_POST['c_site']) && isset($_POST['c_content']) && App::frontend()->context()->posts->commentsActive();

                // Posting a comment
                if ($post_comment) {
                    if (!empty($_POST['f_mail'])) {
                        // Spam honeypot
                        Http::head(412, 'Precondition Failed');
                        header('Content-Type: text/plain');
                        echo 'So Long, and Thanks For All the Fish';

                        // Exits immediately the application to preserve the server.
                        dotclear_exit();
                    }

                    $name    = isset($_POST['c_name'])    && is_string($name = $_POST['c_name']) ? $name : '';
                    $mail    = isset($_POST['c_mail'])    && is_string($mail = $_POST['c_mail']) ? $mail : '';
                    $site    = isset($_POST['c_site'])    && is_string($site = $_POST['c_site']) ? $site : '';
                    $content = isset($_POST['c_content']) && is_string($content = $_POST['c_content']) ? $content : '';
                    $preview = !empty($_POST['preview']);

                    $raw_content = $content;

                    if ($content !== '') {
                        # --BEHAVIOR-- publicBeforeCommentTransform -- string
                        $buffer = App::behavior()->callBehavior('publicBeforeCommentTransform', $content);
                        if ($buffer !== '') {
                            $content = $buffer;
                        } else {
                            if (App::blog()->settings()->get('system')->getBool('wiki_comments', false)) {
                                App::filter()->initWikiComment();
                            } else {
                                App::filter()->initWikiSimpleComment();
                            }

                            $content = App::filter()->wikiTransform($content);
                        }

                        $content = App::filter()->HTMLfilter($content);
                    }

                    App::frontend()->context()->comment_preview['content']    = $content;
                    App::frontend()->context()->comment_preview['rawcontent'] = $raw_content;
                    App::frontend()->context()->comment_preview['name']       = $name;
                    App::frontend()->context()->comment_preview['mail']       = $mail;
                    App::frontend()->context()->comment_preview['site']       = $site;

                    if ($preview) {
                        # --BEHAVIOR-- publicBeforeCommentPreview -- ArrayObject
                        App::behavior()->callBehavior('publicBeforeCommentPreview', App::frontend()->context()->comment_preview);

                        $html = App::frontend()->context()->comment_preview['content'];
                        # --BEHAVIOR-- coreContentFilter -- string, array<int, array<int, string>> -- since 2.34
                        # deprecated since 2.40 cope with coreContentFilterV2 instead
                        App::behavior()->callBehavior(
                            'coreContentFilter',
                            'comment',
                            [
                                [&$html, 'html'],
                            ]
                        );
                        App::frontend()->context()->comment_preview['content'] = $html;

                        # --BEHAVIOR-- coreContentFilterV2 -- string, Content[] -- since 2.40
                        $content = new Content('html', App::frontend()->context()->comment_preview['content']);
                        App::behavior()->callBehavior(
                            'coreContentFilterV2',
                            'comment',
                            [
                                $content,
                            ]
                        );
                        App::frontend()->context()->comment_preview['content'] = $content->getContent();

                        App::frontend()->context()->comment_preview['preview'] = true;
                    } else {
                        // Post the comment
                        $cur = App::blog()->openCommentCursor();

                        $cur->setStrField('comment_author', Html::clean($name));
                        $cur->setStrField('comment_site', Html::clean($site));
                        $cur->setStrField('comment_email', Html::clean($mail));
                        $cur->setStrField('comment_content', $content);
                        $cur->setIntField('post_id', App::frontend()->context()->posts->intField('post_id'));
                        $cur->setIntField('comment_status', App::blog()->settings()->get('system')->getBool('comments_pub', false)
                            ? App::status()->comment()::PUBLISHED
                            : App::status()->comment()::UNPUBLISHED);
                        $cur->setStrField('comment_ip', Http::realIP());

                        $url_scan = App::blog()->settings()->get('system')->getStr('url_scan', false) ?: 'query_string';
                        $post_url = App::frontend()->context()->posts->getURL();

                        $redir = $post_url . ($url_scan === 'query_string' ? '&' : '?');

                        try {
                            if (!Text::isEmail($cur->strField('comment_email'))) {
                                throw new Exception(__('You must provide a valid email address.'));
                            }

                            # --BEHAVIOR-- publicBeforeCommentCreate - Cursor
                            App::behavior()->callBehavior('publicBeforeCommentCreate', $cur);
                            if ($cur->intField('post_id') !== 0) {
                                $comment_id = App::blog()->addComment($cur);

                                # --BEHAVIOR-- publicAfterCommentCreate - Cursor, int
                                App::behavior()->callBehavior('publicAfterCommentCreate', $cur, $comment_id);
                            }

                            $redir_arg = App::status()->comment()->isRestricted($cur->intField('comment_status')) ? 'pub=0' : 'pub=1';

                            # --BEHAVIOR-- publicBeforeCommentRedir -- Cursor
                            $redir_arg .= filter_var(App::behavior()->callBehavior('publicBeforeCommentRedir', $cur), FILTER_SANITIZE_URL);

                            header('Location: ' . $redir . $redir_arg);
                        } catch (Exception $e) {
                            App::frontend()->context()->form_error = $e->getMessage();
                        }
                    }
                }

                // The entry
                if (App::frontend()->context()->posts->trackbacksActive()) {
                    // Send additional headers if pingbacks/webmentions are allowed
                    header('X-Pingback: ' . App::blog()->url() . App::url()->getURLFor('xmlrpc', App::blog()->id()));
                    header('Link: <' . App::blog()->url() . App::url()->getURLFor('webmention') . '>; rel="webmention"');
                }

                self::serveDocument('post.html');
            }
        }
    }

    /**
     * Output the Post preview page
     *
     * @param      null|string  $args   The arguments
     */
    public static function preview(?string $args): void
    {
        if (!(bool) preg_match('#^(.+?)/([0-9]+-[0-9a-f]{64})/(.+?)$#', (string) $args, $m)) {
            // The specified Preview URL is malformed.
            self::p404();
        } else {
            $user_id     = $m[1];
            $preview_key = $m[2];
            $post_url    = $m[3];
            if (!App::url()->checkPreviewKey($user_id, $post_url, $preview_key)) {
                // The user has no access to the entry.
                self::p404();
            } else {
                App::frontend()->context()->preview = true;
                if (App::config()->adminUrl() !== '') {
                    App::frontend()->context()->xframeoption = App::config()->adminUrl();
                }

                self::post($post_url);
            }
        }
    }

    /**
     * Output the Feed page
     *
     * @param      null|string  $args   The arguments
     */
    public static function feed(?string $args): void
    {
        $cat_url  = false;
        $post_id  = null;
        $subtitle = '';

        $mime = 'application/rss+xml';

        if ((bool) preg_match('!^([a-z]{2}(-[a-z]{2})?)/(.*)$!', (string) $args, $matches)) {
            // Specific language feed
            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'lang' => $matches[1],
                ]
            );
            $args = $matches[3];
            # --BEHAVIOR-- publicFeedBeforeGetLangs -- ArrayObject, string|null
            App::behavior()->callBehavior('publicFeedBeforeGetLangs', $params, $args);
            App::frontend()->context()->langs = App::blog()->getLangs($params);

            if (App::frontend()->context()->langs->isEmpty()) {
                // The specified language does not exist.
                self::p404();
            }

            App::frontend()->context()->cur_lang = $matches[1];
        }

        if ((bool) preg_match('#^rss2/xslt$#', (string) $args, $matches)) {
            // RSS XSLT stylesheet
            Http::$cache_max_age = 60 * 60 * 24 * 7; // One week cache for XSLT
            self::serveDocument('rss2.xsl', 'text/xml');

            return;
        }

        if ((bool) preg_match('#^(atom|rss2)/comments/(\d+)$#', (string) $args, $matches)) {
            // Post comments feed
            $type     = $matches[1];
            $comments = true;
            $post_id  = (int) $matches[2];
        } elseif ((bool) preg_match('#^(?:category/(.+)/)?(atom|rss2)(/comments)?$#', (string) $args, $matches)) {
            // All posts or comments feed
            $type     = $matches[2];
            $comments = isset($matches[3]);
            if ($matches[1] !== '') {
                // There is a category
                $cat_url = $matches[1];
            }
        } else {
            // The specified Feed URL is malformed.
            self::p404();
        }

        if ($cat_url !== false) {
            // Category feed
            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'cat_url'   => $cat_url,
                    'post_type' => 'post',
                ]
            );
            # --BEHAVIOR-- publicFeedBeforeGetCategories -- ArrayObject, string|null
            App::behavior()->callBehavior('publicFeedBeforeGetCategories', $params, $args);
            App::frontend()->context()->categories = App::blog()->getCategories($params);

            if (App::frontend()->context()->categories->isEmpty()) {
                // The specified category does no exist.
                self::p404();
            }

            $cat_title = App::frontend()->context()->categories->strField('cat_title');
            $subtitle  = ' - ' . $cat_title;
        } elseif ($post_id !== null && $post_id !== 0) {
            // Specific post
            /**
             * @var ArrayObject<string, mixed>
             */
            $params = new ArrayObject(
                [
                    'post_id'   => $post_id,
                    'post_type' => '',
                ]
            );
            # --BEHAVIOR-- publicFeedBeforeGetPosts -- ArrayObject, string|null
            App::behavior()->callBehavior('publicFeedBeforeGetPosts', $params, $args);
            App::frontend()->context()->posts = App::blog()->getPosts($params);

            if (App::frontend()->context()->posts->isEmpty()) {
                # The specified post does not exist.
                self::p404();
            }

            $post_title = App::frontend()->context()->posts->strField('post_title');
            $subtitle   = ' - ' . $post_title;
        }

        $tpl = $type;
        if ($comments) {
            // Comments feed
            $tpl .= '-comments';
            App::frontend()->context()->nb_comment_per_page = App::blog()->settings()->get('system')->getInt('nb_comment_per_feed');
        } else {
            // Posts feed
            App::frontend()->context()->nb_entry_per_page = App::blog()->settings()->get('system')->getInt('nb_post_per_feed');
            App::frontend()->context()->short_feed_items  = App::blog()->settings()->get('system')->getBool('short_feed_items');
        }

        $tpl .= '.xml';

        if ($type === 'atom') {
            $mime = 'application/atom+xml';
        }

        App::frontend()->context()->feed_subtitle = $subtitle;

        $robots_policy = App::blog()->settings()->get('system')->getStr('robots_policy', false);

        header('X-Robots-Tag: ' . App::frontend()->context()::robotsPolicy($robots_policy, ''));
        Http::$cache_max_age = 60 * 60; // 1 hour cache for feed
        self::serveDocument($tpl, $mime);
        if (!$comments && $cat_url === false) {
            // Check if some entries must be published
            App::blog()->publishScheduledEntries();
        }
    }

    /**
     * Cope with incoming Trackbacks
     *
     * @param      null|string  $args   The arguments
     */
    public static function trackback(?string $args): void
    {
        if (!(bool) preg_match('/^\d+$/', (string) $args)) {
            // The specified trackback URL is not an number
            self::p404();
        } else {
            // Save locally post_id from args
            $post_id = (int) $args;

            $args = [
                'post_id' => $post_id,
                'type'    => 'trackback',
            ];

            # --BEHAVIOR-- publicBeforeReceiveTrackback -- string|null
            App::behavior()->callBehavior('publicBeforeReceiveTrackbackV2', $args);

            App::trackback()->receiveTrackback($post_id);
        }
    }

    /**
     * Cope with incoming Webmention
     *
     * @param      null|string  $args   The arguments
     */
    public static function webmention(?string $args): void
    {
        $args = [
            'type' => 'webmention',
        ];

        # --BEHAVIOR-- publicBeforeReceiveTrackback -- string|null
        App::behavior()->callBehavior('publicBeforeReceiveTrackbackV2', $args);

        App::trackback()->receiveWebmention();
    }

    /**
     * Cope with XML-RPC services URLs
     *
     * Limited to pingbacks only
     *
     * @param      null|string  $args   The arguments
     */
    public static function xmlrpc(?string $args): void
    {
        $blog_id = (string) preg_replace('#^([^/]*).*#', '$1', (string) $args);
        App::frontend()->xmlrpc($blog_id)->serve();
    }

    /**
     * Rick Roll script kiddies which try the administrative page wordpress URLs on the blog :-)
     *
     * https://example.com/wp-admin and https://example.com/wp-login
     *
     * @param      null|string  $args   The arguments
     */
    public static function wpfaker(?string $args): never
    {
        // Rick Roll script kiddies
        Http::redirect('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        dotclear_exit();
    }
}
