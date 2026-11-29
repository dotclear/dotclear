<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\pages;

use ArrayObject;
use Dotclear\App;
use Dotclear\Core\Content;
use Dotclear\Core\Url;
use Dotclear\Core\Frontend\Utility;
use Dotclear\Helper\File\Path;
use Dotclear\Helper\Html\Html;
use Dotclear\Helper\Network\Http;
use Dotclear\Helper\Text;
use Exception;

/**
 * @brief   The module frontend URL.
 * @ingroup pages
 */
class FrontendUrl extends Url
{
    /**
     * Output the Page page.
     *
     * @param   null|string     $args   The arguments
     */
    public static function pages(?string $args): void
    {
        if (empty($args)) {
            // No page was specified.
            self::p404();
        } else {
            App::blog()->withoutPassword(false);

            $params = new ArrayObject([
                'post_type' => 'page',
                'post_url'  => $args,
            ]);

            # --BEHAVIOR-- publicPagesBeforeGetPosts -- ArrayObject, string
            App::behavior()->callBehavior('publicPagesBeforeGetPosts', $params, $args);

            $params = $params->getArrayCopy();

            App::frontend()->context()->posts = App::blog()->getPosts($params);

            $cp = new ArrayObject([
                'content'    => '',
                'rawcontent' => '',
                'name'       => '',
                'mail'       => '',
                'site'       => '',
                'preview'    => false,
                'remember'   => false,
            ]);

            App::frontend()->context()->comment_preview = $cp;

            App::blog()->withoutPassword(true);

            if (App::frontend()->context()->posts->isEmpty()) {
                # The specified page does not exist.
                self::p404();
            } else {
                $post_id       = App::frontend()->context()->posts->intField('post_id');
                $post_password = App::frontend()->context()->posts->strField('post_password');

                # Password protected entry
                if ($post_password !== '' && !(bool) App::frontend()->context()->preview) {
                    # Get passwords cookie
                    if (isset($_COOKIE['dc_passwd']) && is_string($_COOKIE['dc_passwd'])) {
                        $pwd_cookie = json_decode($_COOKIE['dc_passwd'], null, 512, JSON_THROW_ON_ERROR);
                        $pwd_cookie = $pwd_cookie === null ? [] : (array) $pwd_cookie;
                    } else {
                        $pwd_cookie = [];
                    }

                    # Check for match
                    # Note: We must prefix post_id key with '#'' in pwd_cookie array in order to avoid integer conversion
                    # because MyArray["12345"] is treated as MyArray[12345]
                    if ((!empty($_POST['password']) && $_POST['password'] === $post_password)
                        || (isset($pwd_cookie['#' . $post_id]) && $pwd_cookie['#' . $post_id] === $post_password)) {
                        $pwd_cookie['#' . $post_id] = $post_password;
                        setcookie('dc_passwd', json_encode($pwd_cookie, JSON_THROW_ON_ERROR), ['expires' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                    } else {
                        self::serveDocument('password-form.html', 'text/html', false);

                        return;
                    }
                }

                $post_comment = isset($_POST['c_name']) && isset($_POST['c_mail']) && isset($_POST['c_site']) && isset($_POST['c_content']) && App::frontend()->context()->posts->commentsActive();

                # Posting a comment
                if ($post_comment) {
                    # Spam trap
                    if (!empty($_POST['f_mail'])) {
                        Http::head(412, 'Precondition Failed');
                        header('Content-Type: text/plain');
                        echo 'So Long, and Thanks For All the Fish';
                        # Exits immediately the application to preserve the server.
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

                        # --BEHAVIOR-- coreContentFilter -- string, array<string[]> -- since 2.34
                        # deprecated since 2.40 cope with coreContentFilterV2 instead
                        App::behavior()->callBehavior(
                            'coreContentFilter',
                            'comment',
                            [
                                [&$content, 'html'],
                            ]
                        );

                        // Get back the $content value using '' . to force string casting (not sure about $content value after behavior)
                        App::frontend()->context()->comment_preview['content'] = '' . $content;

                        # --BEHAVIOR-- coreContentFilterV2 -- string, Content[] -- since 2.40
                        $_content = new Content('html', $content);
                        App::behavior()->callBehavior(
                            'coreContentFilterV2',
                            'comment',
                            [
                                $_content,
                            ]
                        );
                        App::frontend()->context()->comment_preview['content'] = $_content->getContent();

                        App::frontend()->context()->comment_preview['preview'] = true;
                    } else {
                        # Post the comment
                        $cur = App::blog()->openCommentCursor();

                        $cur->setStrField('comment_author', Html::clean($name));
                        $cur->setStrField('comment_site', Html::clean($site));
                        $cur->setStrField('comment_email', Html::clean($mail));
                        $cur->setStrField('comment_content', $content);
                        $cur->setIntField('post_id', App::frontend()->context()->posts->intField('post_id'));
                        $cur->setIntField('comment_status', App::blog()->settings()->get('system')->getBool('comments_pub', false) ? App::status()->comment()::PUBLISHED : App::status()->comment()::PENDING);
                        $cur->setStrField('comment_ip', Http::realIP());

                        $url_scan = App::blog()->settings()->get('system')->getStr('url_scan', false) ?: 'query_string';
                        $post_url = App::frontend()->context()->posts->getURL();

                        $redir = $post_url . ($url_scan === 'query_string' ? '&' : '?');

                        try {
                            if (!Text::isEmail($cur->strField('comment_email'))) {
                                throw new Exception(__('You must provide a valid email address.'));
                            }

                            # --BEHAVIOR-- publicBeforeCommentCreate -- Cursor
                            App::behavior()->callBehavior('publicBeforeCommentCreate', $cur);
                            if ($cur->intField('post_id') !== 0) {
                                $comment_id = App::blog()->addComment($cur);

                                # --BEHAVIOR-- publicAfterCommentCreate -- Cursor, int
                                App::behavior()->callBehavior('publicAfterCommentCreate', $cur, $comment_id);
                            }

                            $redir_arg = App::status()->comment()->isRestricted($cur->intField('comment_status')) ? 'pub=0' : 'pub=1';

                            header('Location: ' . $redir . $redir_arg);
                        } catch (Exception $e) {
                            App::frontend()->context()->form_error = $e->getMessage();
                        }
                    }
                }

                # The entry
                if (App::frontend()->context()->posts->trackbacksActive()) {
                    // Send additional headers if pingbacks/webmentions are allowed
                    header('X-Pingback: ' . App::blog()->url() . App::url()->getURLFor('xmlrpc', App::blog()->id()));
                    header('Link: <' . App::blog()->url() . App::url()->getURLFor('webmention') . '>; rel="webmention"');
                }

                $theme            = App::blog()->settings()->get('system')->getStr('theme', false);
                $tplset           = is_string($tplset = App::themes()->moduleInfo($theme, 'tplset')) ? $tplset : '';
                $module_root      = is_string($module_root = App::plugins()->moduleInfo('pages', 'root')) ? $module_root : '';
                $default_template = Path::real($module_root) . DIRECTORY_SEPARATOR . Utility::TPL_ROOT . DIRECTORY_SEPARATOR;
                if ($tplset !== '' && is_dir($default_template . $tplset)) {
                    App::frontend()->template()->setPath(App::frontend()->template()->getPath(), $default_template . $tplset);
                } else {
                    App::frontend()->template()->setPath(App::frontend()->template()->getPath(), $default_template . App::config()->defaultTplset());
                }

                self::serveDocument('page.html');
            }
        }
    }

    /**
     * Output the Page preview page.
     *
     * @param   null|string     $args   The arguments
     */
    public static function pagespreview(?string $args): void
    {
        if (!(bool) preg_match('#^(.+?)/([0-9]+-[0-9a-f]{64})/(.+?)$#', (string) $args, $m)) {
            # The specified Preview URL is malformed.
            self::p404();
        } else {
            $user_id     = $m[1];
            $preview_key = $m[2];
            $post_url    = $m[3];
            if (!App::url()->checkPreviewKey($user_id, $post_url, $preview_key)) {
                # The user has no access to the entry.
                self::p404();
            } else {
                App::frontend()->context()->preview = true;
                if (App::config()->adminUrl() !== '') {
                    App::frontend()->context()->xframeoption = App::config()->adminUrl();
                }

                self::pages($post_url);
            }
        }
    }
}
