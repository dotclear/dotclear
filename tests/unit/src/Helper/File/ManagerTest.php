<?php

declare(strict_types=1);

namespace Dotclear\Helper\File {
    use Closure;

    // Holds the mock callback

    function move_uploaded_file(string $from, string $to): bool
    {
        return MoveUploadedFileMock::$callback instanceof Closure
            ? (MoveUploadedFileMock::$callback)($from, $to)
            : \move_uploaded_file($from, $to); // fallback to real function
    }

    /**
     * @param  resource|null  $context
     */
    function rename(string $from, string $to, mixed $context = null): bool
    {
        return RenameMock::$callback instanceof Closure
            ? (RenameMock::$callback)($from, $to, $context)
            : \rename($from, $to, $context); // fallback to real function
    }

    /**
     * @param  resource|null  $context
     */
    function unlink(string $filename, mixed $context = null): bool
    {
        return UnlinkMock::$callback instanceof Closure
            ? (UnlinkMock::$callback)($filename, $context)
            : \unlink($filename, $context); // fallback to real function
    }

    /**
     * @param  resource|null  $context
     */
    function rmdir(string $filename, mixed $context = null): bool
    {
        return RmdirMock::$callback instanceof Closure
            ? (RmdirMock::$callback)($filename, $context)
            : \rmdir($filename, $context); // fallback to real function
    }

    function is_writable(string $filename): bool
    {
        return IsWritableMock::$callback instanceof Closure
            ? (IsWritableMock::$callback)($filename)
            : \is_writable($filename); // fallback to real function
    }

    final class MoveUploadedFileMock
    {
        /**
         * @var null|Closure(string, string): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string, string): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class RenameMock
    {
        /**
         * @var null|Closure(string, string, resource|null): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string, string, resource|null): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class UnlinkMock
    {
        /**
         * @var null|Closure(string, resource|null): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string, resource|null): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class RmdirMock
    {
        /**
         * @var null|Closure(string, resource|null): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string, resource|null): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class IsWritableMock
    {
        /**
         * @var null|Closure(string): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }
}

namespace Dotclear\Tests\Helper\File {
    use Dotclear\Helper\File\IsWritableMock;
    use Dotclear\Helper\File\MoveUploadedFileMock;
    use Dotclear\Helper\File\RenameMock;
    use Dotclear\Helper\File\RmdirMock;
    use Dotclear\Helper\File\UnlinkMock;
    use Closure;
    use Exception;
    use PHPUnit\Framework\Attributes\Depends;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;

    class ManagerTest extends TestCase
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
            MoveUploadedFileMock::set(null);
            RenameMock::set(null);
            UnlinkMock::set(null);
            RmdirMock::set(null);
            IsWritableMock::set(null);

            chmod($this->root, 0o755);
            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md');
            }
            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-unlink.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-unlink.md');
            }
            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-perm.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-perm.md');
            }
            if (is_dir($this->root . DIRECTORY_SEPARATOR . 'dir-rmdir')) {
                rmdir($this->root . DIRECTORY_SEPARATOR . 'dir-rmdir');
            }
            if (is_dir($this->root . DIRECTORY_SEPARATOR . 'dir-perm')) {
                rmdir($this->root . DIRECTORY_SEPARATOR . 'dir-perm');
            }
            if (is_dir($this->root . DIRECTORY_SEPARATOR . 'dir-item')) {
                rmdir($this->root . DIRECTORY_SEPARATOR . 'dir-item');
            }
            foreach (['dir-hidden', 'dir-visible', 'dir-excluded', 'dir-hidden-sub', 'dir-excluded-path', 'dir-unlink-error'] as $dirname) {
                $dirpath = $this->root . DIRECTORY_SEPARATOR . $dirname;
                if (is_dir($dirpath)) {
                    \Dotclear\Helper\File\Files::deltree($dirpath);
                }
            }
            $child = $this->root . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'child';
            if (is_dir($child)) {
                rmdir($child);
            }
            foreach (['out-link', 'out-file-link'] as $link) {
                $linkpath = $this->root . DIRECTORY_SEPARATOR . $link;
                if (is_link($linkpath)) {
                    unlink($linkpath);
                }
            }
        }

        public function test(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $this->assertSame(
                $this->root,
                $manager->getRoot()
            );
            $this->assertSame(
                $this->url,
                $manager->getRootUrl()
            );
        }

        #[Depends('test')]
        public function testUnknown(): void
        {
            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Invalid root directory.');

            new \Dotclear\Helper\File\Manager($this->root . DIRECTORY_SEPARATOR . 'unknown');
        }

        #[Depends('testUnknown')]
        public function testStdProperties(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $dir     = [
                'dirs'  => $manager->getDirs(),
                'files' => $manager->getFiles(),
            ];

            $this->assertSame(
                $this->root,
                $manager->getRoot()
            );
            $this->assertSame(
                $this->url,
                $manager->getRootUrl()
            );
            $this->assertEquals(
                [
                    'dirs'  => [],
                    'files' => [],
                ],
                $dir
            );
        }

        #[Depends('testStdProperties')]
        public function testChdir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->chdir('sub');

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'sub',
                $manager->getPwd()
            );
        }

        #[Depends('testChdir')]
        public function testChdirException(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Invalid directory.');

            $manager->chdir('unknown');

            $this->assertSame(
                $this->root,
                $manager->getPwd()
            );
        }

        #[Depends('testChdirException')]
        public function testChdirExceptionExclusion(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExclusion($this->root . DIRECTORY_SEPARATOR . 'sub');

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory is excluded.');

            $manager->chdir('sub');

            $this->assertSame(
                $this->root,
                $manager->getPwd()
            );
        }

        #[Depends('testChdirExceptionExclusion')]
        public function testWritable(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->chdir('sub');

            $current = fileperms($manager->getPwd());

            $this->assertTrue(
                $manager->writable()
            );

            chmod($manager->getPwd(), 0o400);

            $this->assertFalse(
                $manager->writable()
            );

            chmod($manager->getPwd(), (int) $current);
        }

        #[Depends('testWritable')]
        public function testAddDirExclusion(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExclusion([$this->root . DIRECTORY_SEPARATOR . 'private']);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Invalid directory.');

            $manager->chdir($this->root . DIRECTORY_SEPARATOR . 'private');

            $this->assertSame(
                $this->root,
                $manager->getPwd()
            );

            $manager->chdir('sub');

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'sub',
                $manager->getPwd()
            );
        }

        #[Depends('testAddDirExclusion')]
        public function testGetDir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExclusion([$this->root . DIRECTORY_SEPARATOR . 'private']);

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
        }

        #[Depends('testGetDir')]
        public function testGetSubDir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->chdir('sub');
            $manager->getDir();

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'sub',
                $manager->getPwd()
            );
            $this->assertEquals(
                1,
                count($manager->getDirs())
            );
            $this->assertEquals(
                1,
                count($manager->getFiles())
            );
            // Extract basenames
            $dirs  = [];
            $files = [];
            foreach ($manager->getDirs() as $dir) {
                $dirs[] = $dir->basename;
            }
            foreach ($manager->getFiles() as $file) {
                $files[] = $file->basename;
            }

            $this->assertEquals(
                [
                    'FileManager',
                ],
                $dirs
            );
            $this->assertEquals(
                [
                    'valid.md',
                ],
                $files
            );

            $this->assertTrue(
                $manager->inFiles('sub' . DIRECTORY_SEPARATOR . 'valid.md')
            );
            $this->assertFalse(
                $manager->inFiles('sub' . DIRECTORY_SEPARATOR . 'unknown.md')
            );
        }

        #[Depends('testGetSubDir')]
        public function testGetDirWithExclusionPattern(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExclusion([$this->root . DIRECTORY_SEPARATOR . 'private']);
            // @phpstan-ignore method.deprecated
            $manager->setExcludePattern('/excluded\.md$/');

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
                2,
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
                    'jail.md',
                    'valid.md',
                ],
                $files
            );
        }

        public function testGetDirWithMultipleExclusionPatterns(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExcludePattern('/excluded\.md$/');
            $manager->addExcludePattern('/jail\.md$/');
            $manager->getDir(false, false);

            $this->assertSame(
                ['valid.md'],
                array_map(static fn (\Dotclear\Helper\File\File $file): string => $file->basename, $manager->getFiles())
            );
        }

        #[Depends('testGetDirWithExclusionPattern')]
        public function testGetRootDir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            // Extract basenames
            $dirs = [];
            foreach ($manager->getRootDirs() as $dir) {
                $dirs[] = $dir->basename;
            }
            usort($dirs, strcasecmp(...));

            $this->assertEquals(
                [
                    'FileManager',
                    'private',
                    'sub',
                ],
                $dirs
            );
        }

        #[Depends('testGetRootDir')]
        public function testUploadFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            // @phpstan-ignore method.deprecated
            $manager->setExcludePattern('/stop\.md$/');

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md');
            }

            // Mock move_uploaded_file()
            MoveUploadedFileMock::set(fn (string $from, string $to): bool => copy($from, $to));

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'valid-clone.md',
                $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'valid-clone.md')
            );

            $manager->getDir();

            $this->assertTrue(
                $manager->inFiles('valid-clone.md')
            );

            // Test exceptions

            // Mock move_uploaded_file()
            MoveUploadedFileMock::set(fn (string $from, string $to): bool => false);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('An error occurred while writing the file.');

            $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'valid-clone.md', true);

            // Mock move_uploaded_file()
            MoveUploadedFileMock::set(fn (string $from, string $to): bool => copy($from, $to));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('File already exists.');

            $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'valid-clone.md');

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-clone.md');
            }

            // Mock move_uploaded_file()
            MoveUploadedFileMock::set(fn (string $from, string $to): bool => copy($from, $to));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Uploading this file is not allowed.');

            $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'stop.md');

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'stop.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'stop.md');
            }

            $manager->chdir('sub');
            $current = fileperms($manager->getPwd());
            chmod($manager->getPwd(), 0o400);

            // Mock move_uploaded_file()
            MoveUploadedFileMock::set(fn (string $from, string $to): bool => copy($from, $to));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Cannot write in this directory.');

            $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'valid-clone.md');

            chmod($manager->getPwd(), (int) $current);

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'stop.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'stop.md');
            }

            // Unmock move_uploaded_file()
            MoveUploadedFileMock::set(null);
        }

        #[Depends('testUploadFile')]
        public function testUploadBits(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            // @phpstan-ignore method.deprecated
            $manager->setExcludePattern('/warning\.md$/');

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-bits.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-bits.md');
            }

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'valid-bits.md',
                $manager->uploadBits('valid-bits.md', 'I\'m validl!')
            );

            $manager->getDir();

            $this->assertTrue(
                $manager->inFiles('valid-bits.md')
            );

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'valid-bits.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'valid-bits.md');
            }

            // Test exceptions

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Uploading this file is not allowed.');

            $manager->uploadBits('warning.md', 'I\'m validl!');

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'warning.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'warning.md');
            }

            $manager->chdir('sub');
            $current = fileperms($manager->getPwd());
            chmod($manager->getPwd(), 0o400);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Cannot write in this directory.');

            $manager->uploadBits('valid-bits.md', 'I\'m validl!');

            chmod($manager->getPwd(), (int) $current);

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md');
            }

            $manager->chdir('');
            $manager->uploadBits('valid-bits.md', 'I\'m validl!');
            chmod($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md', 0o400);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('An error occurred while writing the file.');

            $manager->uploadBits('valid-bits.md', 'I\'m validl!');

            chmod($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md', 0o755);
            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-bits.md');
            }
        }

        #[Depends('testUploadBits')]
        public function testMakeDir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (is_dir($this->root . DIRECTORY_SEPARATOR . 'hello')) {
                @rmdir($this->root . DIRECTORY_SEPARATOR . 'hello');
            }

            $manager->makeDir('hello');
            $manager->chdir('hello');

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'hello',
                $manager->getPwd()
            );

            $manager->chdir('');
            $manager->removeDir('hello');

            $this->assertFalse(
                is_dir($this->root . DIRECTORY_SEPARATOR . 'hello')
            );
        }

        #[Depends('testMakeDir')]
        public function testMoveFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (file_exists($this->root . DIRECTORY_SEPARATOR . 'hello.md')) {
                unlink($this->root . DIRECTORY_SEPARATOR . 'hello.md');
            }

            $manager->moveFile('jail.md', 'hello.md');
            $manager->getDir();

            $this->assertFalse(
                $manager->inFiles('jail.md')
            );
            $this->assertTrue(
                $manager->inFiles('hello.md')
            );

            $manager->moveFile('hello.md', 'jail.md');

            // Test exceptions

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Source file does not exist.');

            $manager->moveFile('hello.md', 'hello-clone.md');

            $manager->chdir('sub');

            $current = fileperms($manager->getPwd());
            chmod($manager->getPwd(), 0o500);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Destination directory is not writable.');

            $manager->moveFile('sub' . DIRECTORY_SEPARATOR . 'valid.md', 'sub' . DIRECTORY_SEPARATOR . 'valid-clone.md');

            chmod($manager->getPwd(), (int) $current);
        }

        #[Depends('testMoveFile')]
        public function testMoveFileError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            // Mock rename()
            RenameMock::set(fn (string $from, string $to, $context = null): bool => false);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Unable to rename file.');

            $manager->moveFile('valid.md', 'valid-error.md');

            // Unmock rename()
            RenameMock::set(null);
        }

        public function testUploadAndMoveWriteGuards(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->addExcludePattern('/blocked\.md$/');
            $this->assertExceptionMessage(
                'Uploading this file is not allowed.',
                fn (): string => $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'blocked.md')
            );

            $this->assertExceptionMessage(
                'File already exists.',
                fn (): string => $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'valid.md')
            );

            IsWritableMock::set(static fn (string $filename): bool => false);

            try {
                $this->assertExceptionMessage(
                    'Cannot write in this directory.',
                    fn (): string => $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'new.md')
                );
                $this->assertExceptionMessage(
                    'Cannot write in this directory.',
                    fn (): string => $manager->uploadBits('new.md', 'content')
                );
                $this->assertExceptionMessage(
                    'Destination directory is not writable.',
                    fn () => $manager->moveFile('valid.md', 'sub/new.md')
                );
            } finally {
                IsWritableMock::set(null);
            }

            $this->assertExceptionMessage(
                'An error occurred while writing the file.',
                fn (): string => $manager->uploadBits('sub', 'content')
            );

            MoveUploadedFileMock::set(static fn (string $from, string $to): bool => false);

            try {
                $this->assertExceptionMessage(
                    'An error occurred while writing the file.',
                    fn (): string => $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'new.md')
                );
            } finally {
                MoveUploadedFileMock::set(null);
            }
        }

        public function testJailGuards(): void
        {
            $manager = new ManagerTester($this->root, $this->url);
            $manager->setWorkingDirectory('');

            $this->assertFalse($manager->writable());

            $manager->setWorkingDirectory('/tmp');

            $this->assertFalse($manager->isPathInJail('/tmp'));
            $this->assertExceptionMessage(
                'Destination directory is not in jail.',
                fn (): string => $manager->uploadFile($this->root . DIRECTORY_SEPARATOR . 'valid.md', 'outside.md')
            );
            $this->assertExceptionMessage(
                'Destination directory is not in jail.',
                fn (): string => $manager->uploadBits('outside.md', 'content')
            );
        }

        #[Depends('testMoveFileError')]
        public function testRemoveFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->uploadBits('valid-file.md', 'I\'m validl!');
            $manager->removeFile('valid-file.md');
            $manager->getDir();

            $this->assertFalse(
                $manager->inFiles('valid-file.md')
            );

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-file.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-file.md');
            }
        }

        #[Depends('testRemoveFile')]
        public function testRemoveFileUnlinkError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-unlink.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-unlink.md');
            }

            $manager->uploadBits('valid-unlink.md', 'I\'m validl!');

            // Mock unlink()
            UnlinkMock::set(fn (string $filename, $context = null): bool => false);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('File cannot be removed.');

            $manager->removeFile('valid-unlink.md');

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-unlink.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-unlink.md');
            }

            // Unmock unlink()
            UnlinkMock::set(null);
        }

        #[Depends('testRemoveFileUnlinkError')]
        public function testRemoveFileInJailError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('File is not in jail.');

            $manager->removeFile('valid-injail.md');
        }

        #[Depends('testRemoveFileInJailError')]
        public function testRemoveFilePermError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-perm.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-perm.md');
            }

            $manager->uploadBits('valid-perm.md', 'I\'m validl!');
            $current = fileperms($manager->getPwd());
            chmod($manager->getPwd(), 0o500);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('File cannot be removed.');

            $manager->removeFile('valid-perm.md');

            chmod($manager->getPwd(), (int) $current);
            chmod($this->root, 0o755);

            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-perm.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-perm.md');
            }
        }

        #[Depends('testRemoveFilePermError')]
        public function testRemoveDir(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->makeDir('valid-dir');
            $manager->removeDir('valid-dir');

            $this->assertFalse(
                is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-dir')
            );

            if (is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-dir')) {
                rmdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-dir');
            }
        }

        #[Depends('testRemoveDir')]
        public function testRemoveDirRmdirError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-rmdir')) {
                rmdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-rmdir');
            }

            $manager->makeDir('dir-rmdir');

            // Mock rmdir()
            RmdirMock::set(fn (string $filename, $context = null): bool => false);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory cannot be removed.');

            $manager->removeDir('dir-rmdir');

            if (is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-rmdir')) {
                rmdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-rmdir');
            }

            // Unmock rmdir()
            RmdirMock::set(null);
        }

        #[Depends('testRemoveDirRmdirError')]
        public function testRemoveDirInJailError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory is not in jail.');

            $manager->removeDir('dir-jail');
        }

        #[Depends('testRemoveDirInJailError')]
        public function testRemoveDirPermError(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-perm')) {
                rmdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-perm');
            }

            $manager->makeDir('dir-perm');

            // Mock is_writable()
            IsWritableMock::set(fn (string $filename): bool => false);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory cannot be removed.');

            $manager->removeDir('dir-perm');

            if (is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-perm')) {
                rmdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-perm');
            }

            // Unmock is_writable()
            IsWritableMock::set(null);
        }

        #[Depends('testRemoveDirPermError'), RunInSeparateProcess]
        public function testRemoveItem(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            if (is_dir($this->root . DIRECTORY_SEPARATOR . 'dir-item')) {
                @rmdir($this->root . DIRECTORY_SEPARATOR . 'dir-item');
            }
            if (file_exists($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-item.md')) {
                unlink($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-item.md');
            }

            $manager->makeDir('dir-item');
            $manager->chdir('dir-item');

            $this->assertEquals(
                $this->root . DIRECTORY_SEPARATOR . 'dir-item',
                $manager->getPwd()
            );

            $manager->chdir('');
            $manager->removeItem('dir-item');

            $this->assertFalse(
                is_dir($this->root . DIRECTORY_SEPARATOR . 'dir-item')
            );

            $manager->uploadBits('valid-item.md', 'I\'m validl!');
            $manager->removeItem('valid-item.md');
            $manager->getDir();

            $this->assertFalse(
                $manager->inFiles($manager->getPwd() . DIRECTORY_SEPARATOR . 'valid-item.md')
            );
        }

        public function testRemoveDirWithHiddenFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->makeDir('dir-hidden');
            file_put_contents($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-hidden' . DIRECTORY_SEPARATOR . '.DS_Store', 'metadata');

            $manager->removeDir('dir-hidden');

            $this->assertFalse(
                is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-hidden')
            );
        }

        public function testRemoveDirWithVisibleFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->makeDir('dir-visible');
            $file = $manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-visible' . DIRECTORY_SEPARATOR . 'visible.md';
            file_put_contents($file, 'visible');

            try {
                $manager->removeDir('dir-visible');
                $this->fail('Expected exception was not thrown.');
            } catch (Exception $exception) {
                $this->assertSame('Directory cannot be removed.', $exception->getMessage());
            }

            $this->assertFileExists($file);
            $this->assertDirectoryExists(dirname($file));
        }

        public function testRemoveDirWithExcludedFile(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->addExcludePattern('/^excluded\.md$/');

            $manager->makeDir('dir-excluded');
            file_put_contents($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-excluded' . DIRECTORY_SEPARATOR . 'excluded.md', 'excluded');

            $manager->removeDir('dir-excluded');

            $this->assertFalse(
                is_dir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-excluded')
            );
        }

        public function testLegacyExcludePattern(): void
        {
            $manager = new ManagerTester($this->root, $this->url);
            $manager->setLegacyExcludePattern('/excluded\.md$/');

            $this->assertTrue($manager->isFileExcluded('excluded.md'));
            $this->assertFalse($manager->isFileExcluded('valid.md'));
        }

        public function testGetDirUnreadable(): void
        {
            $manager = new ManagerTester($this->root, $this->url);
            $manager->setWorkingDirectory($this->root . DIRECTORY_SEPARATOR . 'does-not-exist');

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Unable to read directory.');

            $manager->getDir();
        }

        public function testSortHandlerWithParentEntry(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            mkdir($this->root . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'child');
            $manager->chdir('sub');
            $manager->getDir();

            $dirs = $manager->getDirs();
            $this->assertCount(2, $dirs);
            $this->assertTrue($dirs[0]->parent);
            $this->assertSame('FileManager', $dirs[0]->basename);
            $this->assertSame('child', $dirs[1]->basename);
        }

        public function testMoveFileJailErrors(): void
        {
            $manager = new ManagerTester($this->root, $this->url);

            // Source outside the jail
            $manager->inJailOverride = static fn (string $path): bool => !str_contains($path, 'valid.md');
            try {
                $manager->moveFile('valid.md', 'copied.md');
                $this->fail('Expected source out of jail exception.');
            } catch (Exception $exception) {
                $this->assertSame('File is not in jail.', $exception->getMessage());
            }

            // Destination directory outside the jail
            $manager->inJailOverride = static fn (string $path): bool => $path !== $manager->getRoot();
            try {
                $manager->moveFile('valid.md', 'copied.md');
                $this->fail('Expected destination out of jail exception.');
            } catch (Exception $exception) {
                $this->assertSame('File is not in jail.', $exception->getMessage());
            }
        }

        public function testRemoveDirWithHiddenSubDirectory(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);

            $manager->makeDir('dir-hidden-sub');
            mkdir($manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-hidden-sub' . DIRECTORY_SEPARATOR . '.hidden-sub');

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory cannot be removed.');

            $manager->removeDir('dir-hidden-sub');
        }

        public function testRemoveDirWithExcludedPath(): void
        {
            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->makeDir('dir-excluded-path');
            $excluded = $manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-excluded-path' . DIRECTORY_SEPARATOR . 'keep.txt';
            file_put_contents($excluded, 'keep');
            $manager->addExclusion([$excluded]);

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Directory cannot be removed.');

            $manager->removeDir('dir-excluded-path');
        }

        public function testRemoveDirWithHiddenFileUnlinkError(): void
        {
            if (DIRECTORY_SEPARATOR === '\\' || (function_exists('posix_getuid') && posix_getuid() === 0)) {
                $this->markTestSkipped('Permission-based test requires an unprivileged Unix user.');
            }

            $manager = new \Dotclear\Helper\File\Manager($this->root, $this->url);
            $manager->makeDir('dir-unlink-error');
            $hidden = $manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-unlink-error' . DIRECTORY_SEPARATOR . '.DS_Store';
            file_put_contents($hidden, 'metadata');

            $dirpath = $manager->getPwd() . DIRECTORY_SEPARATOR . 'dir-unlink-error';
            chmod($dirpath, 0o555);
            try {
                $this->expectException(Exception::class);
                $this->expectExceptionMessageIsOrContains('Directory cannot be removed.');

                $manager->removeDir('dir-unlink-error');
            } finally {
                chmod($dirpath, 0o755);
            }
        }

        private function assertExceptionMessage(string $message, callable $callback): void
        {
            try {
                $callback();
            } catch (Exception $exception) {
                $this->assertSame($message, $exception->getMessage());

                return;
            }

            $this->fail(sprintf('Expected exception with message "%s".', $message));
        }
    }

    class ManagerTester extends \Dotclear\Helper\File\Manager
    {
        /** @var (Closure(string): bool)|null */
        public ?Closure $inJailOverride = null;

        protected function inJail(string $path): bool
        {
            return $this->inJailOverride instanceof Closure
                ? ($this->inJailOverride)($path)
                : parent::inJail($path);
        }

        public function setWorkingDirectory(string $directory): void
        {
            $this->pwd = $directory;
        }

        public function isPathInJail(string $path): bool
        {
            return $this->inJail($path);
        }

        public function isFileExcluded(string $file): bool
        {
            return $this->isFileExclude($file);
        }

        public function setLegacyExcludePattern(string $pattern): void
        {
            $this->exclude_pattern = $pattern;
        }
    }
}
