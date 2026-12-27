<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\File;

use Exception;
use PHPUnit\Framework\TestCase;

class MediaManagerTest extends TestCase
{
    private string $root;

    private string $url;

    protected function setUp(): void
    {
        $this->root = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', '..', 'fixtures', 'src', 'Helper', 'FileManager']));
        $this->url  = 'https://example.com/public/';
    }

    protected function tearDown(): void
    {
    }

    public function test(): void
    {
        $manager = new \Dotclear\Helper\File\MediaManager($this->root, $this->url);
        $manager->addExclusion([$this->root . DIRECTORY_SEPARATOR . 'private']);

        $this->assertSame(
            $this->root,
            $manager->getRoot()
        );
        $this->assertSame(
            $this->url,
            $manager->getRootUrl()
        );

        $manager->getDir();

        $this->assertSame(
            $this->root,
            $manager->getPwd()
        );

        $this->assertEquals(
            1,
            count($manager->getDirs())
        );
        $this->assertEquals(
            3,
            count($manager->getFiles())
        );

        // Extract basenames
        $dirs  = [];
        $files = [];
        foreach ($manager->getDirs() as $dir) {
            $dirs[] = $dir->relname;
        }
        foreach ($manager->getFiles() as $file) {
            $files[] = $file->relname;
        }

        $this->assertEquals(
            [
                'sub',
            ],
            $dirs
        );
        $this->assertEquals(
            [
                'excluded.md',
                'jail.md',
                'valid.md',
            ],
            $files
        );

        $this->assertTrue(
            $manager->inFiles('jail.md')
        );
        $this->assertFalse(
            $manager->inFiles('unknown.md')
        );

        // Extract basenames
        $rootDirs = [];
        foreach ($manager->getRootDirs() as $dir) {
            $rootDirs[] = $dir->relname;
        }

        // getRootDirs() does not sort sub-directories (filesystem order), only compare content.
        // Excluded directory "private" is not listed.
        $this->assertEqualsCanonicalizing(
            [
                '',
                'sub',
            ],
            $rootDirs
        );
    }

    public function testGetRootDirsSkipsExcludedDirectories(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dc-rootdirs-' . bin2hex(random_bytes(4));

        try {
            foreach (['a', 'b' . DIRECTORY_SEPARATOR . 'c', 'hidden' . DIRECTORY_SEPARATOR . 'deep'] as $dir) {
                mkdir($base . DIRECTORY_SEPARATOR . $dir, 0o777, true);
            }

            $root    = (string) realpath($base);
            $manager = new \Dotclear\Helper\File\MediaManager($root, $this->url);
            $manager->addExclusion([$root . DIRECTORY_SEPARATOR . 'hidden']);

            $rootDirs = array_map(static fn (\Dotclear\Helper\File\MediaFile $dir): string => $dir->relname, $manager->getRootDirs());

            // Neither the excluded directory nor its sub-directories
            $this->assertEqualsCanonicalizing(
                [
                    '',
                    'a',
                    'b',
                    'b/c',
                ],
                $rootDirs
            );
        } finally {
            \Dotclear\Helper\File\Files::deltree($base);
        }
    }

    public function testGetDirWithoutSortingAndWithPatternExclusion(): void
    {
        $manager = new \Dotclear\Helper\File\MediaManager($this->root, $this->url);
        $manager->addExcludePattern('/excluded\.md$/');
        $manager->getDir(false, false);

        $this->assertEqualsCanonicalizing(
            ['jail.md', 'valid.md'],
            array_map(static fn (\Dotclear\Helper\File\MediaFile $file): string => $file->basename, $manager->getFiles())
        );
    }

    public function testGetDirWithParentEntry(): void
    {
        $child = $this->root . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'child';
        mkdir($child);

        try {
            $manager = new \Dotclear\Helper\File\MediaManager($this->root, $this->url);
            $manager->chdir('sub');
            $manager->getDir();

            $dirs = $manager->getDirs();
            $this->assertCount(2, $dirs);
            $this->assertTrue($dirs[0]->parent);
            $this->assertSame('FileManager', $dirs[0]->basename);
            $this->assertSame('child', $dirs[1]->basename);
        } finally {
            rmdir($child);
        }
    }

    public function testGetDirUnreadable(): void
    {
        $manager = new MediaManagerTester($this->root, $this->url);
        $manager->setWorkingDirectory($this->root . DIRECTORY_SEPARATOR . 'does-not-exist');

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('Unable to read directory.');

        $manager->getDir();
    }
}

class MediaManagerTester extends \Dotclear\Helper\File\MediaManager
{
    public function setWorkingDirectory(string $directory): void
    {
        $this->pwd = $directory;
    }
}
