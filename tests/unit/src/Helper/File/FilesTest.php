<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\File;

use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class FilesTest extends TestCase
{
    // Test folder
    public const TEST_FOLDER = 'dotclear_temp_files';

    // Permissions
    public const WRITE_ONLY = 0o200;

    public const READ_ONLY = 0o400;

    public const READ_WRITE_EXECUTE = 0o700;

    public const READ_WRITE_EXECUTE_USER_GROUP = 0o770;

    public const FULL_ACCESS = 0o777;

    private string $testDirectory;

    private string $providerDirectory;

    protected function setUp(): void
    {
        $this->providerDirectory = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', '..', 'fixtures', 'src', 'Helper', 'File']));
        $this->testDirectory     = implode(DIRECTORY_SEPARATOR, [realpath(sys_get_temp_dir()), self::TEST_FOLDER]);

        // Create a temporary test folder and copy provided files in it
        if (!is_dir($this->testDirectory)) {
            mkdir($this->testDirectory);
        }
        if (!is_dir($this->testDirectory)) {
            throw new Exception(sprintf('Unable to create %s temporary directory', $this->testDirectory));
        }
    }

    protected function tearDown(): void
    {
        // Remove the temporary test folder including content
        if (is_dir($this->testDirectory)) {
            \Dotclear\Helper\File\Files::deltree($this->testDirectory);
            clearstatcache(true, $this->testDirectory);
        }
    }

    protected function getTempDir(): string
    {
        $dir = implode(DIRECTORY_SEPARATOR, [$this->testDirectory, uniqid('phpunit_')]);
        mkdir($dir);
        if (!is_dir($dir)) {
            throw new Exception(sprintf('Unable to create temporary directory %s', $dir));
        }

        // Create 3 files in it
        touch(implode(DIRECTORY_SEPARATOR, [$dir, '02-two.txt']));
        touch(implode(DIRECTORY_SEPARATOR, [$dir, '1-one.txt']));
        touch(implode(DIRECTORY_SEPARATOR, [$dir, '30-three.txt']));

        return $dir;
    }

    protected function delTempDir(string $dir): void
    {
        if (is_dir($dir)) {
            \Dotclear\Helper\File\Files::deltree($dir);
        }
    }

    public function test(): void
    {
        $this->assertTrue(
            is_dir($this->testDirectory)
        );
    }

    #[Depends('test')]
    public function testLock(): void
    {
        $dir = $this->getTempDir();

        $this->assertSame(
            '',
            \Dotclear\Helper\File\Files::lock('unknown.file')
        );
        $this->assertSame(
            'Can\'t create file',
            \Dotclear\Helper\File\Files::getlastLockError()
        );

        $this->assertSame(
            '',
            \Dotclear\Helper\File\Files::lock($dir)
        );
        $this->assertSame(
            'Can\'t lock a directory',
            \Dotclear\Helper\File\Files::getlastLockError()
        );

        $file = implode(DIRECTORY_SEPARATOR, [$dir, '1-one.txt']);

        $this->assertEquals(
            $file,
            \Dotclear\Helper\File\Files::lock($file)
        );
        $this->assertNull(
            \Dotclear\Helper\File\Files::lock($file)
        );

        \Dotclear\Helper\File\Files::unlock($file);

        $this->assertEquals(
            $file,
            \Dotclear\Helper\File\Files::lock($file)
        );

        $file_lock = implode(DIRECTORY_SEPARATOR, [$this->providerDirectory, 'watchdog.lock']);
        if (file_exists($file_lock)) {
            unlink($file_lock);
        }

        $lock = \Dotclear\Helper\File\Files::lock($file_lock, true);

        $this->assertEquals(
            $file_lock,
            $lock
        );
        $this->assertTrue(
            file_exists($file_lock)
        );

        \Dotclear\Helper\File\Files::unlock((string) $lock);

        clearstatcache(true, (string) $lock);

        $this->assertFalse(
            file_exists((string) $lock)
        );

        $this->delTempDir($dir);
    }

    /**
     * Scan a directory. For that we use the /../fixtures/files which contains
     * know files
     */
    #[Depends('testLock')]
    public function testScanDir(): void
    {
        $dir = $this->getTempDir();

        // Normal (sorted)
        $this->assertEquals(
            ['.', '..', '02-two.txt', '1-one.txt', '30-three.txt'],
            \Dotclear\Helper\File\Files::scandir($dir)
        );

        // Not sorted: order depends on the filesystem, only compare content
        $this->assertEqualsCanonicalizing(
            ['.', '..', '02-two.txt', '30-three.txt', '1-one.txt'],
            \Dotclear\Helper\File\Files::scandir($dir, false)
        );

        // Don't exists
        $this->expectException(Exception::class);
        \Dotclear\Helper\File\Files::scandir('thisdirectorydontexists');

        $this->delTempDir($dir);
    }

    /**
     * Test the extension
     */
    #[Depends('testScanDir')]
    public function testExtension(): void
    {
        $this->assertSame(
            'txt',
            \Dotclear\Helper\File\Files::getExtension('fichier.txt')
        );
        $this->assertSame(
            '',
            \Dotclear\Helper\File\Files::getExtension('fichier')
        );
    }

    /**
     * Test the mime type with two well know mimetype
     * Normally if a file type is unknow it must have a application/octet-stream mimetype
     * javascript files might have an application/x-javascript mimetype regarding
     * W3C spec.
     * See http://en.wikipedia.org/wiki/Internet_media_type for all mimetypes
     */
    #[Depends('testExtension')]
    public function testGetMimeType(): void
    {
        $this->assertSame(
            'text/plain',
            \Dotclear\Helper\File\Files::getMimeType('fichier.txt')
        );
        $this->assertSame(
            'text/css',
            \Dotclear\Helper\File\Files::getMimeType('fichier.css')
        );
        $this->assertSame(
            'text/javascript',
            \Dotclear\Helper\File\Files::getMimeType('fichier.js')
        );

        $this->assertSame(
            'application/octet-stream',
            \Dotclear\Helper\File\Files::getMimeType('fichier.dummy')
        );
    }

    /**
     * There's a lot of mimetypes. Only test if mimetypes array is not empty
     */
    #[Depends('testGetMimeType')]
    public function testMimeTypes(): void
    {
        $this->assertNotCount(
            0,
            \Dotclear\Helper\File\Files::mimeTypes()
        );
    }

    /**
     * Try to register a new mimetype: test/test which don't exists
     */
    #[Depends('testMimeTypes')]
    public function testRegisterMimeType(): void
    {
        \Dotclear\Helper\File\Files::registerMimeTypes(['tst' => 'text/test']);

        $this->assertContains(
            'text/test',
            \Dotclear\Helper\File\Files::mimeTypes()
        );
    }

    /**
     * Test if a file is deletable. Under windows every file is deletable
     * TODO: Do it under an Unix/Unix-like system
     */
    #[Depends('testRegisterMimeType')]
    public function testFileIsDeletable(): void
    {
        $dir = $this->getTempDir();

        $tmpname = tempnam($dir, 'testFileIsDeletable');
        $file    = fopen((string) $tmpname, 'w+');

        $this->assertTrue(
            \Dotclear\Helper\File\Files::isDeletable((string) $tmpname)
        );

        if ($file !== false) {
            fclose($file);
        }

        $this->delTempDir($dir);
    }

    /**
     * Test if a directory is deletable
     */
    #[Depends('testFileIsDeletable')]
    public function testDirIsDeletable(): void
    {
        $dir = $this->getTempDir();

        $dirname = $dir . DIRECTORY_SEPARATOR . 'testDirIsDeletable';
        mkdir($dirname, self::READ_WRITE_EXECUTE_USER_GROUP);

        $ret = \Dotclear\Helper\File\Files::isDeletable($dirname);

        $this->assertTrue(
            $ret
        );

        $this->delTempDir($dir);
    }

    /**
     * Test if a directory containing only hidden files is deletable
     */
    #[Depends('testDirIsDeletable')]
    public function testDirIsDeletableWithHiddenFile(): void
    {
        $dir = $this->getTempDir();

        $dirname = $dir . DIRECTORY_SEPARATOR . 'testDirIsDeletableWithHiddenFile';
        mkdir($dirname, self::READ_WRITE_EXECUTE_USER_GROUP);
        file_put_contents($dirname . DIRECTORY_SEPARATOR . '.DS_Store', 'metadata');

        $this->assertTrue(
            \Dotclear\Helper\File\Files::isDeletable($dirname)
        );

        file_put_contents($dirname . DIRECTORY_SEPARATOR . 'visible.md', 'visible');

        $this->assertFalse(
            \Dotclear\Helper\File\Files::isDeletable($dirname)
        );

        $this->delTempDir($dir);
    }

    /**
     * Test if a directory is deletable
     * TODO: Do it under Unix/Unix-like system
     */
    #[Depends('testDirIsDeletableWithHiddenFile')]
    public function testDirIsNotDeletable(): void
    {
        $dir = $this->getTempDir();

        $dirname = $dir . DIRECTORY_SEPARATOR . 'testDirIsNotDeletable';

        // Test with a non existing dir
        $this->assertFalse(
            \Dotclear\Helper\File\Files::isDeletable($dirname)
        );

        $this->delTempDir($dir);
    }

    /**
     * Create a directories structure and delete it
     */
    #[Depends('testDirIsNotDeletable')]
    public function testDeltree(): void
    {
        $dir = $this->getTempDir();

        $dirstructure = implode(DIRECTORY_SEPARATOR, [$dir, 'testDeltree', 'tests', 'are', 'good', 'for', 'you']);
        mkdir($dirstructure, self::READ_WRITE_EXECUTE, true);
        touch($dirstructure . DIRECTORY_SEPARATOR . 'file.txt');
        $del = \Dotclear\Helper\File\Files::deltree(implode(DIRECTORY_SEPARATOR, [$dir, 'testDeltree']));

        $this->assertTrue(
            $del
        );
        $this->assertFalse(
            is_dir($this->testDirectory . DIRECTORY_SEPARATOR . 'testDeltree')
        );

        $this->delTempDir($dir);
    }

    public function testFileOperationFailureBranches(): void
    {
        $dir  = $this->getTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'existing.txt';
        file_put_contents($file, 'content');

        $this->assertFalse(\Dotclear\Helper\File\Files::deltree($file));

        try {
            \Dotclear\Helper\File\Files::makeDir($file);
            $this->fail('Expected file/directory name collision to fail.');
        } catch (Exception $exception) {
            $this->assertStringContainsString('A file or a link already exists', $exception->getMessage());
        }

        try {
            \Dotclear\Helper\File\Files::putContent($dir . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'file.txt', 'content');
            $this->fail('Expected a missing parent directory to prevent opening the file.');
        } catch (Exception $exception) {
            $this->assertSame('Unable to open file.', $exception->getMessage());
        }

        $this->assertNull(\Dotclear\Helper\File\Files::lock($file, true));
        $this->assertNull(\Dotclear\Helper\File\Files::getLockHandle($file));
        \Dotclear\Helper\File\Files::unlock($file);

        $this->delTempDir($dir);
    }

    /**
     * There's a know bug on windows system with filemtime,
     * so this test might fail within this system
     */
    #[Depends('testDeltree')]
    public function testTouch(): void
    {
        $dir = $this->getTempDir();

        $file_name = tempnam($dir, 'testTouch');
        $fts       = time() - 3;
        touch((string) $file_name, $fts);
        clearstatcache(true, (string) $file_name);

        \Dotclear\Helper\File\Files::touch((string) $file_name);

        clearstatcache(true, (string) $file_name);

        $sts = filemtime((string) $file_name);

        $this->assertGreaterThan(
            $fts,
            $sts
        );

        $this->delTempDir($dir);
    }

    /**
     * Make a single directory
     */
    #[Depends('testTouch')]
    public function testMakeDir(): void
    {
        $dir = $this->getTempDir();

        // Test no parent
        $dirPath = $dir . DIRECTORY_SEPARATOR . 'testMakeDir';
        \Dotclear\Helper\File\Files::makeDir($dirPath);

        $this->assertTrue(
            is_dir($dirPath)
        );

        \Dotclear\Helper\File\Files::deltree($dirPath);

        // Test with void name
        try {
            \Dotclear\Helper\File\Files::makeDir('');
        } catch (Exception) {
            $this->fail();
        }

        // test with already existing dir
        try {
            \Dotclear\Helper\File\Files::makeDir($dir);
        } catch (Exception) {
            $this->fail();
        }

        $this->delTempDir($dir);
    }

    /**
     * Make a directory structure
     */
    #[Depends('testMakeDir')]
    public function testMakeDirWithParent(): void
    {
        $dir = $this->getTempDir();

        // Test multitple parent
        $dirPath = $dir . DIRECTORY_SEPARATOR . 'testMakeDirWithParent/is/a/test/directory/';
        \Dotclear\Helper\File\Files::makeDir($dirPath, true);

        $path = '';
        foreach ([$dir . DIRECTORY_SEPARATOR . 'testMakeDirWithParent', 'is', 'a', 'test', 'directory'] as $p) {
            $path .= $p . DIRECTORY_SEPARATOR;
            $this->assertTrue(
                is_dir($path)
            );
        }

        $this->delTempDir($dir);
    }

    /**
     * Try to create an forbidden directory
     * Under windows try to create a reserved directory
     * Under Unix/Unix-like sytem try to create a directory at root dir
     */
    #[Depends('testMakeDirWithParent')]
    public function testMakeDirImpossible(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $dir = 'COM1'; // Windows system forbid that name
        } else {
            $dir = '/dummy'; // On Unix system can't create a directory at root
        }

        $this->expectException(Exception::class);
        \Dotclear\Helper\File\Files::makeDir($dir);
    }

    #[Depends('testMakeDirImpossible')]
    public function testInheritChmod(): void
    {
        $dir = $this->getTempDir();

        $dirName    = $dir . DIRECTORY_SEPARATOR . 'testInheritChmod';
        $sonDirName = $dirName . DIRECTORY_SEPARATOR . 'anotherDir';

        mkdir($dirName, self::FULL_ACCESS);
        mkdir($sonDirName);
        $parentPerms = fileperms($dirName);
        \Dotclear\Helper\File\Files::inheritChmod($sonDirName);
        $sonPerms = fileperms($sonDirName);

        $this->assertTrue(
            $sonPerms === $parentPerms
        );

        $this->delTempDir($dir);
    }

    #[Depends('testInheritChmod')]
    public function testInheritChmodDirMode(): void
    {
        $dir = $this->getTempDir();

        $dirName    = $dir . DIRECTORY_SEPARATOR . 'testInheritChmodDirMode';
        $sonDirName = $dirName . DIRECTORY_SEPARATOR . 'anotherDir';

        \Dotclear\Helper\File\Files::$dir_mode = self::READ_WRITE_EXECUTE_USER_GROUP;
        mkdir($dirName, self::FULL_ACCESS);
        mkdir($sonDirName);
        $parentPerms = fileperms($dirName);
        \Dotclear\Helper\File\Files::inheritChmod($sonDirName);
        $sonPerms = fileperms($sonDirName);

        $this->assertFalse(
            $sonPerms === $parentPerms
        );
        $this->assertEquals(
            16888,  // Aka self::READ_WRITE_EXECUTE_USER_GROUP
            $sonPerms
        );

        $this->delTempDir($dir);
    }

    #[Depends('testInheritChmodDirMode')]
    public function testPutContent(): void
    {
        $dir = $this->getTempDir();

        $content  = 'A Content';
        $filename = $dir . DIRECTORY_SEPARATOR . 'testPutContent.txt';
        \Dotclear\Helper\File\Files::putContent($filename, $content);

        $this->assertEquals(
            $content,
            file_get_contents($filename)
        );

        $this->delTempDir($dir);
    }

    #[Depends('testPutContent')]
    public function testPutContentException(): void
    {
        $dir = $this->getTempDir();

        // Test exceptions
        $content  = 'A Content';
        $filename = $dir . DIRECTORY_SEPARATOR . 'testPutContentException.txt';
        @unlink($filename);
        \Dotclear\Helper\File\Files::putContent($filename, $content);

        chmod($filename, self::READ_ONLY); // Read only

        clearstatcache(true, $filename);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('File is not writable.');

        \Dotclear\Helper\File\Files::putContent($filename, 'unwritable');

        chmod($filename, self::READ_WRITE_EXECUTE);

        $this->delTempDir($dir);
    }

    #[Depends('testPutContentException')]
    public function testSize(): void
    {
        $this->assertSame(
            '512 B',
            \Dotclear\Helper\File\Files::size(512)
        );
        $this->assertSame(
            '1 KB',
            \Dotclear\Helper\File\Files::size(1024)
        );
        $this->assertSame(
            '2 KB',
            \Dotclear\Helper\File\Files::size(1024 + 1024 + 1)
        );
        $this->assertSame(
            '1 MB',
            \Dotclear\Helper\File\Files::size(1024 * 1024)
        );
        $this->assertSame(
            '1 GB',
            \Dotclear\Helper\File\Files::size(1024 * 1024 * 1024)
        );
        $this->assertSame(
            '3 GB',
            \Dotclear\Helper\File\Files::size(1024 * 1024 * 1024 * 3)
        );
        $this->assertSame(
            '1 TB',
            \Dotclear\Helper\File\Files::size(1024 * 1024 * 1024 * 1024)
        );
    }

    #[Depends('testSize')]
    public function testStr2Bytes(): void
    {
        $this->assertSame(
            (float) 512,
            \Dotclear\Helper\File\Files::str2bytes('512B')
        );
        $this->assertSame(
            (float) 512,
            \Dotclear\Helper\File\Files::str2bytes('512 B')
        );
        $this->assertSame(
            (float) 1024,
            \Dotclear\Helper\File\Files::str2bytes('1k')
        );
        $this->assertSame(
            (float) 1024 * 1024,
            \Dotclear\Helper\File\Files::str2bytes('1M')
        );
        $this->assertSame(
            (float) 2 * 1024 * 1024 * 1024,
            \Dotclear\Helper\File\Files::str2bytes('2G')
        );
    }

    /**
     * Test uploadStatus
     *
     * This must fail until Files::uploadStatus don't handle UPLOAD_ERR_EXTENSION
     */
    #[Depends('testStr2Bytes')]
    public function testUploadStatus(): void
    {
        $this->assertTrue(\Dotclear\Helper\File\Files::uploadStatus($this->uploadedFile(UPLOAD_ERR_OK)));
        $this->assertTrue(\Dotclear\Helper\File\Files::uploadStatus($this->uploadedFile(999)));
    }

    /**
     * @param ?int  $error  Upload error code, null for a file array without error entry
     */
    #[DataProvider('dataProviderUploadStatusErrors')]
    public function testUploadStatusErrors(?int $error, string $message): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains($message);

        \Dotclear\Helper\File\Files::uploadStatus($this->uploadedFile($error));
    }

    /**
     * @return array<string, array{?int, string}>
     */
    public static function dataProviderUploadStatusErrors(): array
    {
        return [
            'missing error'          => [null, 'Not an uploaded file.'],
            'ini size'               => [UPLOAD_ERR_INI_SIZE, 'The uploaded file exceeds the maximum file size allowed.'],
            'form size'              => [UPLOAD_ERR_FORM_SIZE, 'The uploaded file exceeds the maximum file size allowed.'],
            'partial'                => [UPLOAD_ERR_PARTIAL, 'The uploaded file was only partially uploaded.'],
            'no file'                => [UPLOAD_ERR_NO_FILE, 'No file was uploaded.'],
            'no temporary directory' => [UPLOAD_ERR_NO_TMP_DIR, 'Missing a temporary folder.'],
            'write failure'          => [UPLOAD_ERR_CANT_WRITE, 'Failed to write file to disk.'],
            'extension failure'      => [UPLOAD_ERR_EXTENSION, 'A PHP extension stopped the file upload.'],
        ];
    }

    /**
     * Build a $_FILES like entry for Files::uploadStatus()
     *
     * @param ?int  $error  Upload error code, null to omit the error entry
     *
     * @return array{name: string, type: string, size: int, tmp_name: string, error?: int, full_path: string}
     */
    private function uploadedFile(?int $error): array
    {
        $file = [
            'name'      => 'test.txt',
            'type'      => 'text/plain',
            'size'      => 0,
            'tmp_name'  => '',
            'full_path' => 'test.txt',
        ];
        if ($error !== null) {
            $file['error'] = $error;
        }

        return $file;
    }

    #[Depends('testUploadStatus')]
    public function testGetDirList(): void
    {
        $dir = $this->getTempDir();

        $arr = [];
        \Dotclear\Helper\File\Files::getDirList($dir, $arr);

        $this->assertNotSame(
            [],
            $arr
        );
        $this->assertArrayHasKey(
            'files',
            $arr
        );
        $this->assertArrayHasKey(
            'dirs',
            $arr
        );
        $this->assertNotSame(
            [],
            $arr['files']
        );
        $this->assertNotSame(
            [],
            $arr['dirs']
        );

        // Deep structure read
        $dirstructure = implode(DIRECTORY_SEPARATOR, [$dir, 'testGetDirList', 'tests', 'are', 'good', 'for', 'you']);
        mkdir($dirstructure, self::READ_WRITE_EXECUTE, true);
        \Dotclear\Helper\File\Files::getDirList(implode(DIRECTORY_SEPARATOR, [$dir, 'testGetDirList']), $arr);

        $this->assertNotSame(
            [],
            $arr['dirs']
        );

        \Dotclear\Helper\File\Files::deltree(implode(DIRECTORY_SEPARATOR, [$dir, 'testGetDirList']));

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains(sprintf('%s is not a directory.', $dir . DIRECTORY_SEPARATOR . 'void'));

        \Dotclear\Helper\File\Files::getDirList($dir . DIRECTORY_SEPARATOR . 'void', $arr);
    }

    public function testGetDirListExcludesRepositoryFolders(): void
    {
        $dir              = $this->getTempDir();
        $repositoryFolder = $dir . DIRECTORY_SEPARATOR . '.git';
        mkdir($repositoryFolder);
        touch($repositoryFolder . DIRECTORY_SEPARATOR . 'ignored.txt');

        $list = \Dotclear\Helper\File\Files::getDirList($dir);

        $this->assertNotNull($list);
        $this->assertArrayHasKey('dirs', $list);
        $this->assertArrayHasKey('files', $list);
        $this->assertNotContains($repositoryFolder, $list['dirs']);
        $this->assertNotContains($repositoryFolder . DIRECTORY_SEPARATOR . 'ignored.txt', $list['files']);

        $this->delTempDir($dir);
    }

    public function testGetDirListFollowsSymlinksButNotLoops(): void
    {
        $dir    = $this->getTempDir();
        $sub    = $dir . DIRECTORY_SEPARATOR . 'sub';
        $target = $dir . DIRECTORY_SEPARATOR . 'target';
        $loop   = $sub . DIRECTORY_SEPARATOR . 'loop';
        $link   = $dir . DIRECTORY_SEPARATOR . 'link';
        mkdir($sub);
        mkdir($target);
        touch($target . DIRECTORY_SEPARATOR . 'linked.txt');

        try {
            if (!@symlink($dir, $loop) || !@symlink($target, $link)) {
                $this->markTestSkipped('Symbolic links are not supported here.');
            }

            // Must not loop forever through sub/loop -> parent directory
            $list = \Dotclear\Helper\File\Files::getDirList($dir);

            $this->assertNotNull($list);
            $this->assertArrayHasKey('dirs', $list);
            $this->assertArrayHasKey('files', $list);
            $this->assertNotContains($loop, $list['dirs']);
            $this->assertContains($sub, $list['dirs']);
            // Other symbolic links are still followed
            $this->assertContains($link, $list['dirs']);
            $this->assertContains($link . DIRECTORY_SEPARATOR . 'linked.txt', $list['files']);
        } finally {
            // Remove links first (deltree() would follow them)
            foreach ([$loop, $link] as $item) {
                if (is_link($item)) {
                    unlink($item);
                }
            }
            $this->delTempDir($dir);
        }
    }

    public function testDeltreeRemovesLinksNotTheirTargets(): void
    {
        $base    = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dc-deltree-' . bin2hex(random_bytes(4));
        $outside = $base . DIRECTORY_SEPARATOR . 'outside';
        $tree    = $base . DIRECTORY_SEPARATOR . 'tree';
        $source  = $base . DIRECTORY_SEPARATOR . 'theme-source';
        $link    = $base . DIRECTORY_SEPARATOR . 'theme-link';

        mkdir($outside . DIRECTORY_SEPARATOR . 'dir', 0o777, true);
        mkdir($outside . DIRECTORY_SEPARATOR . 'empty');
        file_put_contents($outside . DIRECTORY_SEPARATOR . 'secret.txt', 'secret');
        file_put_contents($outside . DIRECTORY_SEPARATOR . 'dir' . DIRECTORY_SEPARATOR . 'inner.txt', 'inner');
        mkdir($tree . DIRECTORY_SEPARATOR . 'sub', 0o777, true);
        file_put_contents($tree . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'own.txt', 'own');
        mkdir($source);
        file_put_contents($source . DIRECTORY_SEPARATOR . '_define.php', '<?php');

        try {
            if (!@symlink($outside . DIRECTORY_SEPARATOR . 'secret.txt', $tree . DIRECTORY_SEPARATOR . 'link-file')
                || !@symlink($outside . DIRECTORY_SEPARATOR . 'dir', $tree . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'link-dir')
                || !@symlink($outside . DIRECTORY_SEPARATOR . 'empty', $tree . DIRECTORY_SEPARATOR . 'link-empty')
                || !@symlink($source, $link)
            ) {
                $this->markTestSkipped('Symbolic links are not supported here.');
            }

            // A directory containing links to a file, a directory and an empty directory outside
            $this->assertTrue(\Dotclear\Helper\File\Files::deltree($tree));
            $this->assertFalse(file_exists($tree));
            $this->assertFileExists($outside . DIRECTORY_SEPARATOR . 'secret.txt');
            $this->assertFileExists($outside . DIRECTORY_SEPARATOR . 'dir' . DIRECTORY_SEPARATOR . 'inner.txt');
            $this->assertDirectoryExists($outside . DIRECTORY_SEPARATOR . 'empty');

            // A directory which is itself a link (ex: theme outside themes folder): only the link is removed
            $this->assertTrue(\Dotclear\Helper\File\Files::deltree($link));
            $this->assertFalse(is_link($link));
            $this->assertFileExists($source . DIRECTORY_SEPARATOR . '_define.php');

            // Same with a trailing separator
            if (@symlink($source, $link)) {
                $this->assertTrue(\Dotclear\Helper\File\Files::deltree($link . DIRECTORY_SEPARATOR));
                $this->assertFalse(is_link($link));
                $this->assertFileExists($source . DIRECTORY_SEPARATOR . '_define.php');
            }

            // A broken link is removed too
            $broken = $base . DIRECTORY_SEPARATOR . 'broken-link';
            if (@symlink($base . DIRECTORY_SEPARATOR . 'missing', $broken)) {
                $this->assertTrue(\Dotclear\Helper\File\Files::deltree($broken));
                $this->assertFalse(is_link($broken));
            }
        } finally {
            \Dotclear\Helper\File\Files::deltree($base);
        }
    }

    private function skipIfPermissionsUnsupported(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || (function_exists('posix_getuid') && posix_getuid() === 0)) {
            $this->markTestSkipped('Permission-based test requires an unprivileged Unix user.');
        }
    }

    public function testDirIsDeletableWithUnwritableParent(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir  = $this->getTempDir();
        $root = $dir . DIRECTORY_SEPARATOR . 'locked-parent';
        $sub  = $root . DIRECTORY_SEPARATOR . 'child';
        mkdir($root);
        mkdir($sub);

        chmod($root, 0o555);
        try {
            $this->assertFalse(\Dotclear\Helper\File\Files::isDeletable($sub));
        } finally {
            chmod($root, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testDeltreeFailsOnUnremovableLink(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir    = $this->getTempDir();
        $target = $dir . DIRECTORY_SEPARATOR . 'target.txt';
        $sub    = $dir . DIRECTORY_SEPARATOR . 'locked';
        $link   = $sub . DIRECTORY_SEPARATOR . 'link';
        file_put_contents($target, 'content');
        mkdir($sub);
        if (!@symlink($target, $link)) {
            $this->markTestSkipped('Symbolic links are not supported here.');
        }

        chmod($sub, 0o555);
        try {
            $this->assertFalse(\Dotclear\Helper\File\Files::deltree($dir));
            $this->assertFileExists($target);
        } finally {
            chmod($sub, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testDeltreeFailsOnUnremovableDirectory(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir   = $this->getTempDir();
        $root  = $dir . DIRECTORY_SEPARATOR . 'locked-parent';
        $child = $root . DIRECTORY_SEPARATOR . 'child';
        mkdir($root);
        mkdir($child);

        chmod($root, 0o555);
        try {
            $this->assertFalse(@\Dotclear\Helper\File\Files::deltree($dir));
        } finally {
            chmod($root, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testDeltreeFailsOnUnremovableFile(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir  = $this->getTempDir();
        $sub  = $dir . DIRECTORY_SEPARATOR . 'locked';
        $file = $sub . DIRECTORY_SEPARATOR . 'file.txt';
        mkdir($sub);
        file_put_contents($file, 'content');

        chmod($sub, 0o555);
        try {
            $this->assertFalse(@\Dotclear\Helper\File\Files::deltree($dir));
        } finally {
            chmod($sub, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testDeltreeReturnsFalseOnUnreadableDirectory(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir = $this->getTempDir();
        $sub = $dir . DIRECTORY_SEPARATOR . 'unreadable';
        mkdir($sub);
        file_put_contents($sub . DIRECTORY_SEPARATOR . 'file.txt', 'content');

        chmod($sub, 0o000);
        try {
            $this->assertFalse(\Dotclear\Helper\File\Files::deltree($dir));
        } finally {
            chmod($sub, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testGetDirListUnreadableDirectory(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir = $this->getTempDir();
        $sub = $dir . DIRECTORY_SEPARATOR . 'unreadable';
        mkdir($sub);

        chmod($sub, 0o000);
        try {
            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Unable to open directory.');

            \Dotclear\Helper\File\Files::getDirList($sub);
        } finally {
            chmod($sub, 0o755);
            $this->delTempDir($dir);
        }
    }

    public function testLockCreatesMissingParentDirectory(): void
    {
        $dir  = $this->getTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'nested' . DIRECTORY_SEPARATOR . 'lock.txt';

        try {
            $this->assertSame($file, \Dotclear\Helper\File\Files::lock($file));
            $this->assertDirectoryExists(dirname($file));
            $this->assertNotNull(\Dotclear\Helper\File\Files::getLockHandle($file));
        } finally {
            \Dotclear\Helper\File\Files::unlock($file);
            $this->delTempDir($dir);
        }
    }

    public function testLockFailsOnUnreadableExistingFile(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir  = $this->getTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'unreadable.txt';
        file_put_contents($file, 'content');
        chmod($file, 0o000);

        try {
            $this->assertSame('', \Dotclear\Helper\File\Files::lock($file));
            $this->assertSame("Can't open file", \Dotclear\Helper\File\Files::getlastLockError());
        } finally {
            chmod($file, 0o600);
            $this->delTempDir($dir);
        }
    }

    public function testLockFailsWhenAlreadyLockedElsewhere(): void
    {
        $dir  = $this->getTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'locked.txt';
        file_put_contents($file, 'content');

        $code = '$f = fopen($argv[1], "r+"); if ($f && flock($f, LOCK_EX | LOCK_NB)) { echo "LOCKED\n"; flush(); sleep(10); }';
        $cmd  = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg($file);
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        $this->assertIsResource($proc);
        fclose($pipes[0]);

        try {
            $this->assertSame("LOCKED\n", fgets($pipes[1]));
            $this->assertSame('', \Dotclear\Helper\File\Files::lock($file));
            $this->assertSame("Can't lock file", \Dotclear\Helper\File\Files::getlastLockError());
        } finally {
            proc_terminate($proc);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $this->delTempDir($dir);
        }
    }

    public function testUnlockFailsWhenDisposableFileCannotBeRemoved(): void
    {
        $this->skipIfPermissionsUnsupported();

        $dir  = $this->getTempDir();
        $file = $dir . DIRECTORY_SEPARATOR . 'disposable.lock';

        $this->assertSame($file, \Dotclear\Helper\File\Files::lock($file, true));
        chmod($dir, 0o555);
        try {
            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('File cannot be removed.');

            \Dotclear\Helper\File\Files::unlock($file);
        } finally {
            chmod($dir, 0o755);
            $this->delTempDir($dir);
        }
    }

    #[Depends('testGetDirList')]
    public function testTidyFilename(): void
    {
        $this->assertSame(
            'a_test_file.txt',
            \Dotclear\Helper\File\Files::tidyFileName('a test file.txt')
        );
        $this->assertSame(
            '.e_cafe_.txt',
            \Dotclear\Helper\File\Files::tidyFileName('..é café?.txt')
        );
    }
}
