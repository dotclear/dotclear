<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\importExport;

use Exception;
use Generator;
use SimpleXMLElement;
use XMLReader;

/**
 * @brief   WordPress eXtended RSS (WXR) export file reader.
 * @ingroup importExport
 *
 * Reads the XML file produced by WordPress (Tools > Export) and returns
 * its content in the same normalized arrays as the WordPress database reader.
 *
 * The file is read as a stream (XMLReader) so big exports can be imported step by step.
 *
 * @phpstan-import-type WpUser from ModuleImportWp
 * @phpstan-import-type WpCategory from ModuleImportWp
 * @phpstan-import-type WpPost from ModuleImportWp
 * @phpstan-import-type WpComment from ModuleImportWp
 */
class WpXmlReader
{
    /**
     * Known namespaces (WXR version independant).
     */
    protected const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';
    protected const NS_DC      = 'http://purl.org/dc/elements/1.1/';

    /**
     * WordPress export namespace (depends on WXR version).
     */
    protected string $ns_wp = '';

    /**
     * Namespaces declarations of root element.
     */
    protected string $namespaces = '';

    /**
     * Blog URL as written in channel link.
     */
    protected string $blog_url = '';

    /**
     * Blog base site URL.
     */
    protected string $base_url = '';

    /**
     * Blog title.
     */
    protected string $title = '';

    /**
     * @var list<WpUser>    $users
     */
    protected array $users = [];

    /**
     * @var list<WpCategory>    $categories
     */
    protected array $categories = [];

    /**
     * Number of entries (posts and pages) to import.
     */
    protected int $post_count = 0;

    /**
     * Open and scan a WXR file.
     *
     * @param   string  $file   The file path
     *
     * @throws  Exception
     */
    public function __construct(protected string $file)
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new Exception(__('Unable to read the WordPress export file.'));
        }

        $this->scan();
    }

    /**
     * Check if a file looks like a WordPress export file.
     *
     * Only reads the beginning of the file.
     *
     * @param   string  $file   The file path
     */
    public static function check(string $file): bool
    {
        $fp = @fopen($file, 'rb');
        if ($fp === false) {
            return false;
        }

        $head = (string) fread($fp, 8192);
        fclose($fp);

        return str_contains($head, '<rss') && (bool) preg_match('#xmlns:wp="https?://wordpress\.org/export/\d+\.\d+/"#', $head);
    }

    /**
     * Get the blog title.
     */
    public function title(): string
    {
        return $this->title;
    }

    /**
     * Get the blog URL.
     */
    public function blogUrl(): string
    {
        return $this->blog_url;
    }

    /**
     * Get users (WXR authors).
     *
     * @return  list<WpUser>
     */
    public function users(): array
    {
        return $this->users;
    }

    /**
     * Get categories, sorted by WordPress term id.
     *
     * @return  list<WpCategory>
     */
    public function categories(): array
    {
        return $this->categories;
    }

    /**
     * Get number of entries to import.
     */
    public function postCount(): int
    {
        return $this->post_count;
    }

    /**
     * Get entries (posts and pages).
     *
     * @param   int     $offset     The offset
     * @param   int     $limit      The limit (0 = no limit)
     *
     * @return  Generator<int, WpPost>
     */
    public function posts(int $offset = 0, int $limit = 0): Generator
    {
        $index = 0;
        $count = 0;
        foreach ($this->items() as $item) {
            if (!$this->isEntry($item)) {
                continue;
            }

            if ($index++ < $offset) {
                continue;
            }

            if ($limit > 0 && $count >= $limit) {
                break;
            }

            $count++;

            yield $this->parsePost($item);
        }
    }

    /**
     * First pass on file to get blog information, users, categories and entries count.
     *
     * @throws  Exception
     */
    protected function scan(): void
    {
        foreach ($this->channel() as [$ns, $name, $node]) {
            if ($ns === $this->ns_wp) {
                match ($name) {
                    'author'        => $this->users[]      = $this->parseUser($node),
                    'category'      => $this->categories[] = $this->parseCategory($node),
                    'base_blog_url' => $this->base_url     = trim((string) $node),
                    default         => null,
                };
            } elseif ($ns === '') {
                match ($name) {
                    'title' => $this->title    = trim((string) $node),
                    'link'  => $this->blog_url = trim((string) $node),
                    'item'  => $this->isEntry($node) ? $this->post_count++ : null,
                    default => null,
                };
            }
        }

        if ($this->blog_url === '') {
            $this->blog_url = $this->base_url;
        }

        // Sort categories by WordPress term id (lowest first)
        usort($this->categories, fn (array $a, array $b): int => $a['term_id'] <=> $b['term_id']);
    }

    /**
     * Iterate through items.
     *
     * @return  Generator<int, SimpleXMLElement>
     */
    protected function items(): Generator
    {
        foreach ($this->channel() as [$ns, $name, $node]) {
            if ($ns === '' && $name === 'item') {
                yield $node;
            }
        }
    }

    /**
     * Iterate through channel children.
     *
     * @throws  Exception
     *
     * @return  Generator<int, array{0: string, 1: string, 2: SimpleXMLElement}>
     */
    protected function channel(): Generator
    {
        $reader = new XMLReader();
        // No network access (external entities are not loaded by default)
        if (!$reader->open($this->file, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new Exception(__('Unable to read the WordPress export file.'));
        }

        $previous = libxml_use_internal_errors(true);

        try {
            // Find root and channel elements
            $found = false;
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($reader->depth === 0) {
                    $this->readRoot($reader);
                } elseif ($reader->depth === 1 && $reader->localName === 'channel') {
                    $found = true;

                    break;
                }
            }

            if (!$found || $this->ns_wp === '') {
                throw new Exception(__('This file is not a WordPress export file.'));
            }

            // Walk through channel children, skipping their subtrees
            $moved = $reader->read();
            while ($moved && $reader->depth >= 2) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 2) {
                    $ns   = $reader->namespaceURI;
                    $name = $reader->localName;
                    $node = $this->expand($reader);
                    if ($node instanceof SimpleXMLElement) {
                        yield [$ns, $name, $node];
                    }

                    $moved = $reader->next();
                } else {
                    $moved = $reader->read();
                }
            }

            foreach (libxml_get_errors() as $error) {
                if ($error->level === LIBXML_ERR_FATAL) {
                    throw new Exception(sprintf(__('The WordPress export file is not valid XML (line %d).'), $error->line));
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $reader->close();
        }
    }

    /**
     * Read root element (namespaces).
     *
     * @param   XMLReader   $reader     The reader
     *
     * @throws  Exception
     */
    protected function readRoot(XMLReader $reader): void
    {
        if ($reader->localName !== 'rss') {
            throw new Exception(__('This file is not a WordPress export file.'));
        }

        $this->namespaces = '';
        while ($reader->moveToNextAttribute()) {
            if (str_starts_with($reader->name, 'xmlns')) {
                $this->namespaces .= ' ' . $reader->name . '="' . htmlspecialchars($reader->value, ENT_XML1 | ENT_QUOTES) . '"';
                if (preg_match('#^https?://wordpress\.org/export/\d+\.\d+/$#', $reader->value) === 1) {
                    $this->ns_wp = $reader->value;
                }
            }
        }
        $reader->moveToElement();
    }

    /**
     * Expand current reader node as SimpleXMLElement.
     *
     * @param   XMLReader   $reader     The reader
     */
    protected function expand(XMLReader $reader): ?SimpleXMLElement
    {
        $xml = $reader->readOuterXml();
        if ($xml === '') {
            return null;
        }

        // Namespaces are declared on root element only, keep them
        $root = @simplexml_load_string('<wxr' . $this->namespaces . '>' . $xml . '</wxr>', SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($root === false) {
            return null;
        }

        foreach ($root->xpath('/wxr/*') ?: [] as $child) {
            return $child;
        }

        return null;
    }

    /**
     * Get a child value of a node.
     *
     * @param   SimpleXMLElement    $node   The node
     * @param   string              $name   The child name
     * @param   string              $ns     The child namespace
     */
    protected function value(SimpleXMLElement $node, string $name, string $ns = ''): string
    {
        $children = $ns === '' ? $node->children() : $node->children($ns);
        $child    = $children?->{$name};

        return $child instanceof SimpleXMLElement ? (string) $child : '';
    }

    /**
     * Check if an item is an entry to import (post or page, not trashed or auto draft).
     *
     * @param   SimpleXMLElement    $item   The item
     */
    protected function isEntry(SimpleXMLElement $item): bool
    {
        return in_array($this->value($item, 'post_type', $this->ns_wp), ['post', 'page'], true)
            && !in_array($this->value($item, 'status', $this->ns_wp), ModuleImportWp::SKIPPED_STATUS, true);
    }

    /**
     * Parse a WXR author.
     *
     * @param   SimpleXMLElement    $node   The node
     *
     * @return  WpUser
     */
    protected function parseUser(SimpleXMLElement $node): array
    {
        return [
            'wp_id'        => (int) $this->value($node, 'author_id', $this->ns_wp),
            'login'        => trim($this->value($node, 'author_login', $this->ns_wp)),
            'email'        => trim($this->value($node, 'author_email', $this->ns_wp)),
            'url'          => '',
            'display_name' => trim($this->value($node, 'author_display_name', $this->ns_wp)),
            'registered'   => '',
            'first_name'   => trim($this->value($node, 'author_first_name', $this->ns_wp)),
            'last_name'    => trim($this->value($node, 'author_last_name', $this->ns_wp)),
            'description'  => '',
            'rich_editing' => null,
            'role'         => '',
        ];
    }

    /**
     * Parse a WXR category.
     *
     * @param   SimpleXMLElement    $node   The node
     *
     * @return  WpCategory
     */
    protected function parseCategory(SimpleXMLElement $node): array
    {
        return [
            'term_id'     => (int) $this->value($node, 'term_id', $this->ns_wp),
            'slug'        => rawurldecode(trim($this->value($node, 'category_nicename', $this->ns_wp))),
            'name'        => trim($this->value($node, 'cat_name', $this->ns_wp)),
            'description' => trim($this->value($node, 'category_description', $this->ns_wp)),
            'parent'      => rawurldecode(trim($this->value($node, 'category_parent', $this->ns_wp))),
        ];
    }

    /**
     * Parse a WXR item (post or page).
     *
     * @param   SimpleXMLElement    $item   The item
     *
     * @return  WpPost
     */
    protected function parsePost(SimpleXMLElement $item): array
    {
        $categories      = [];
        $tags            = [];
        $item_categories = $item->category;
        foreach ($item_categories instanceof SimpleXMLElement ? $item_categories : [] as $category) {
            $domain = (string) $category['domain'];
            $slug   = rawurldecode(trim((string) $category['nicename']));
            $name   = trim((string) $category);
            if ($domain === 'category' && $slug !== '') {
                $categories[] = ['slug' => $slug, 'name' => $name];
            } elseif ($domain === 'post_tag' && $name !== '') {
                $tags[] = $name;
            }
        }

        $comments    = [];
        $wp_comments = $item->children($this->ns_wp)?->comment;
        foreach ($wp_comments instanceof SimpleXMLElement ? $wp_comments : [] as $comment) {
            $comments[] = $this->parseComment($comment);
        }

        $date     = $this->value($item, 'post_date', $this->ns_wp);
        $modified = $this->value($item, 'post_modified', $this->ns_wp);

        return [
            'wp_id'          => (int) $this->value($item, 'post_id', $this->ns_wp),
            'author'         => trim($this->value($item, 'creator', self::NS_DC)),
            'title'          => $this->value($item, 'title'),
            'date'           => $date,
            'modified'       => $modified !== '' ? $modified : $date,
            'name'           => rawurldecode($this->value($item, 'post_name', $this->ns_wp)),
            'type'           => $this->value($item, 'post_type', $this->ns_wp),
            'status'         => $this->value($item, 'status', $this->ns_wp),
            'password'       => $this->value($item, 'post_password', $this->ns_wp),
            'comment_status' => $this->value($item, 'comment_status', $this->ns_wp),
            'ping_status'    => $this->value($item, 'ping_status', $this->ns_wp),
            'content'        => $this->value($item, 'encoded', self::NS_CONTENT),
            'url'            => $this->relativeUrl($this->value($item, 'link')),
            'categories'     => $categories,
            'tags'           => $tags,
            'pings'          => [],
            'comments'       => $comments,
        ];
    }

    /**
     * Parse a WXR comment.
     *
     * @param   SimpleXMLElement    $node   The node
     *
     * @return  WpComment
     */
    protected function parseComment(SimpleXMLElement $node): array
    {
        return [
            'author'   => $this->value($node, 'comment_author', $this->ns_wp),
            'email'    => $this->value($node, 'comment_author_email', $this->ns_wp),
            'url'      => $this->value($node, 'comment_author_url', $this->ns_wp),
            'ip'       => $this->value($node, 'comment_author_IP', $this->ns_wp),
            'date'     => $this->value($node, 'comment_date', $this->ns_wp),
            'content'  => $this->value($node, 'comment_content', $this->ns_wp),
            'approved' => $this->value($node, 'comment_approved', $this->ns_wp),
            'type'     => $this->value($node, 'comment_type', $this->ns_wp),
        ];
    }

    /**
     * Get an entry URL relative to the blog URL (used to keep old permalinks).
     *
     * @param   string  $link   The entry permalink
     */
    protected function relativeUrl(string $link): string
    {
        $link = trim($link);
        foreach ([$this->blog_url, $this->base_url] as $base) {
            $base = rtrim($base, '/');
            if ($base !== '' && str_starts_with($link, $base)) {
                $link = substr($link, strlen($base));

                break;
            }
        }

        // Plain permalink (?p=123, ?page_id=123) are not kept
        if (str_starts_with(ltrim($link, '/'), '?') || preg_match('#^[a-z]+://#i', $link) === 1) {
            return '';
        }

        return trim(rawurldecode($link), '/');
    }
}
