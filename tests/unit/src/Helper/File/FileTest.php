<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\File;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class FileTest extends TestCase
{
    private string $root;

    private string $url;

    protected function setUp(): void
    {
        $this->root = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', '..', 'fixtures', 'src', 'Helper', 'FileManager']));
        $this->url  = 'https://example.com/public/';
    }

    public function test(): void
    {
        $file = new \Dotclear\Helper\File\File($this->root . DIRECTORY_SEPARATOR . 'valid.md', $this->root);

        $this->assertEquals(
            $this->root . DIRECTORY_SEPARATOR . 'valid.md',
            $file->file
        );
    }

    #[RunInSeparateProcess]
    public function testStdPropertiesFile(): void
    {
        $file = new \Dotclear\Helper\File\File($this->root . DIRECTORY_SEPARATOR . 'valid.md', $this->root, $this->url);

        $this->assertEquals(
            $this->root . DIRECTORY_SEPARATOR . 'valid.md',
            $file->file
        );
        $this->assertSame(
            'valid.md',
            $file->basename
        );
        $this->assertSame(
            $this->root,
            $file->dir
        );
        $this->assertEquals(
            $this->url . 'valid.md',
            $file->file_url
        );
        $this->assertSame(
            rtrim($this->url, '/'),
            $file->dir_url
        );
        $this->assertSame(
            'md',
            $file->extension
        );
        $this->assertSame(
            'valid.md',
            $file->relname
        );
        $this->assertFalse(
            $file->parent
        );
        $this->assertSame(
            'application/octet-stream',
            $file->type
        );
        $this->assertSame(
            'application',
            $file->type_prefix
        );
        $this->assertGreaterThan(
            0,
            $file->mtime
        );
        $this->assertSame(
            12,
            $file->size
        );
        $this->assertGreaterThan(
            0,
            $file->mode
        );
        $this->assertGreaterThan(
            0,
            $file->uid
        );
        $this->assertGreaterThan(
            0,
            $file->gid
        );
        $this->assertTrue(
            $file->w
        );
        $this->assertFalse(
            $file->d
        );
        $this->assertFalse(
            $file->x
        );
        $this->assertTrue(
            $file->f
        );
        $this->assertTrue(
            $file->del
        );
    }

    #[RunInSeparateProcess]
    public function testStdPropertiesDir(): void
    {
        $file = new \Dotclear\Helper\File\File($this->root . DIRECTORY_SEPARATOR . 'sub', $this->root, $this->url);

        $this->assertEquals(
            $this->root . DIRECTORY_SEPARATOR . 'sub',
            $file->file
        );
        $this->assertSame(
            'sub',
            $file->basename
        );
        $this->assertSame(
            $this->root,
            $file->dir
        );
        $this->assertEquals(
            $this->url . 'sub',
            $file->file_url
        );
        $this->assertSame(
            rtrim($this->url, '/'),
            $file->dir_url
        );
        $this->assertSame(
            '',
            $file->extension
        );
        $this->assertSame(
            'sub',
            $file->relname
        );
        $this->assertFalse(
            $file->parent
        );
        $this->assertSame(
            'application/octet-stream',
            $file->type
        );
        $this->assertSame(
            'application',
            $file->type_prefix
        );
        $this->assertGreaterThan(
            0,
            $file->mtime
        );
        $this->assertGreaterThan(
            0,
            $file->size
        );
        $this->assertGreaterThan(
            0,
            $file->mode
        );
        $this->assertGreaterThan(
            0,
            $file->uid
        );
        $this->assertGreaterThan(
            0,
            $file->gid
        );
        $this->assertTrue(
            $file->w
        );
        $this->assertTrue(
            $file->d
        );
        $this->assertTrue(
            $file->x
        );
        $this->assertFalse(
            $file->f
        );
        $this->assertFalse(
            $file->del
        );
        ;
    }

    #[RunInSeparateProcess]
    public function testStdPropertiesDirFile(): void
    {
        $file = new \Dotclear\Helper\File\File($this->root . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'valid.md', $this->root, $this->url);

        $this->assertEquals(
            $this->root . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'valid.md',
            $file->file
        );
        $this->assertSame(
            'valid.md',
            $file->basename
        );
        $this->assertEquals(
            $this->root . '/sub',
            $file->dir
        );
        $this->assertEquals(
            $this->url . 'sub/valid.md',
            $file->file_url
        );
        $this->assertSame(
            rtrim($this->url . 'sub', '/'),
            $file->dir_url
        );
        $this->assertSame(
            'md',
            $file->extension
        );
        $this->assertSame(
            'sub/valid.md',
            $file->relname
        );
        $this->assertFalse(
            $file->parent
        );
        $this->assertSame(
            'application/octet-stream',
            $file->type
        );
        $this->assertSame(
            'application',
            $file->type_prefix
        );
        $this->assertGreaterThan(
            0,
            $file->mtime
        );
        $this->assertGreaterThan(
            0,
            $file->size
        );
        $this->assertGreaterThan(
            0,
            $file->mode
        );
        $this->assertGreaterThan(
            0,
            $file->uid
        );
        $this->assertGreaterThan(
            0,
            $file->gid
        );
        $this->assertTrue(
            $file->w
        );
        $this->assertFalse(
            $file->d
        );
        $this->assertFalse(
            $file->x
        );
        $this->assertTrue(
            $file->f
        );
        $this->assertTrue(
            $file->del
        );
    }

    #[RunInSeparateProcess]
    public function testStdPropertiesDirUp(): void
    {
        $file = new \Dotclear\Helper\File\File(implode(DIRECTORY_SEPARATOR, [$this->root, 'sub', 'subsub', '..']), $this->root, $this->url);

        $this->assertEquals(
            $this->root . DIRECTORY_SEPARATOR . 'sub',
            $file->file
        );
        $this->assertSame(
            'sub',
            $file->basename
        );
        $this->assertSame(
            $this->root,
            $file->dir
        );
        $this->assertEquals(
            $this->url . 'sub',
            $file->file_url
        );
        $this->assertSame(
            rtrim($this->url, '/'),
            $file->dir_url
        );
        $this->assertSame(
            '',
            $file->extension
        );
        $this->assertSame(
            'sub',
            $file->relname
        );
        $this->assertFalse(
            $file->parent
        );
        $this->assertSame(
            'application/octet-stream',
            $file->type
        );
        $this->assertSame(
            'application',
            $file->type_prefix
        );
        $this->assertGreaterThan(
            0,
            $file->mtime
        );
        $this->assertGreaterThan(
            0,
            $file->size
        );
        $this->assertGreaterThan(
            0,
            $file->mode
        );
        $this->assertGreaterThan(
            0,
            $file->uid
        );
        $this->assertGreaterThan(
            0,
            $file->gid
        );
        $this->assertTrue(
            $file->w
        );
        $this->assertTrue(
            $file->d
        );
        $this->assertTrue(
            $file->x
        );
        $this->assertFalse(
            $file->f
        );
        $this->assertFalse(
            $file->del
        );
        ;
    }

    public function testDirWithHiddenFileIsDeletable(): void
    {
        $root = implode(DIRECTORY_SEPARATOR, [sys_get_temp_dir(), 'dotclear_file_hidden_' . uniqid()]);
        $dir  = $root . DIRECTORY_SEPARATOR . 'only-hidden';
        mkdir($dir, 0o700, true);
        file_put_contents($dir . DIRECTORY_SEPARATOR . '.DS_Store', 'metadata');

        try {
            $file = new \Dotclear\Helper\File\File($dir, $root);

            $this->assertTrue($file->d);
            $this->assertTrue($file->del);
        } finally {
            \Dotclear\Helper\File\Files::deltree($root);
        }
    }

    public function testInvalid(): void
    {
        $file = new \Dotclear\Helper\File\File($this->root . DIRECTORY_SEPARATOR . 'invalid.md', $this->root);

        $this->assertSame(
            '',
            $file->file
        );
    }
}
