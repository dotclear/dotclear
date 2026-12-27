<?php

/**
 * @package Dotclear
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper\File;

/**
 * @class File
 *
 * @brief File item class used by Dotclear\Helper\File\Manager. In this class Dotclear\Helper\File\File::$file could
 * be either a file or a directory.
 */
class File
{
    /**
     * Complete path to file
     */
    public string $file = '';

    /**
     * File basename
     */
    public string $basename = '';

    /**
     * File directory name
     */
    public string $dir = '';

    /**
     * File URL
     */
    public string $file_url = '';

    /**
     * File directory URL
     */
    public string $dir_url = '';

    /**
     * File extension
     */
    public string $extension = '';

    /**
     * File path relative to <var>$root</var> given in constructor
     */
    public string $relname = '';

    /**
     * Parent directory (ie. "..")
     */
    public bool $parent = false;

    /**
     * File MimeType
     *
     * @see Dotclear\Helper\File\Files::getMimeType()
     */
    public ?string $type = null;

    /**
     * File MimeType prefix
     */
    public string $type_prefix = '';

    /**
     * File modification timestamp
     */
    public int $mtime = 0;

    /**
     * File size
     */
    public int $size = 0;

    /**
     * File permissions mode
     */
    public int $mode = 0;

    /**
     * File owner ID
     */
    public int $uid = 0;

    /**
     * File group ID
     */
    public int $gid = 0;

    /**
     * True if file or directory is writable
     */
    public bool $w = false;

    /**
     * True if file is a directory
     */
    public bool $d = false;

    /**
     * True if file file is executable or directory is traversable
     */
    public bool $x = false;

    /**
     * True if file is a file
     */
    public bool $f = false;

    /**
     * True if file or directory is deletable
     */
    public bool $del = false;

    /**
     * Constructor
     *
     * Creates an instance of File object.
     *
     * @param string    $file           Absolute file or directory path
     * @param string    $root           File root path
     * @param string    $root_url       File root URL
     */
    public function __construct(string $file, ?string $root, ?string $root_url = '')
    {
        $file = Path::real($file);
        if ($file === false) {
            // File does not exist
            return;
        }

        $stat = stat($file);
        $path = Path::info($file);

        $rel = (string) preg_replace('/^' . preg_quote((string) $root, '/') . '\/?/', '', $file);

        // Properties
        $this->file     = $file;
        $this->basename = $path['basename'];
        $this->dir      = $path['dirname'];
        $this->relname  = $rel;

        // URL
        $this->file_url = $root_url . str_replace('%2F', '/', rawurlencode($rel));
        $this->dir_url  = dirname($this->file_url);

        // File type
        $this->extension   = $path['extension'];
        $this->type        = $this->d ? null : Files::getMimeType($file);
        $this->type_prefix = (string) preg_replace('/^(.+?)\/.+$/', '$1', (string) $this->type);

        // Filesystem infos
        $this->mtime = $stat !== false ? $stat[9] : 0;
        $this->size  = $stat !== false ? $stat[7] : 0;
        $this->mode  = $stat !== false ? $stat[2] : 0;
        $this->uid   = $stat !== false ? $stat[4] : 0;
        $this->gid   = $stat !== false ? $stat[5] : 0;

        // Flags
        $this->w   = is_writable($file);
        $this->d   = is_dir($file);
        $this->f   = is_file($file);
        $this->x   = $this->d && file_exists($file . '/.');
        $this->del = Files::isDeletable($file);
    }
}
