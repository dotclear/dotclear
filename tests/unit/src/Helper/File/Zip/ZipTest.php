<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\File\Zip;

use PHPUnit\Framework\TestCase;
use SplFileInfo;

class ZipTest extends TestCase
{
    public const ZIP_LEGACY = 'legacy.zip';

    public const ZIP_FOLDER = 'dotclear-temp-zip';

    public const ZIP_SUBFOLDER = 'subfolder';

    public const ZIP_FILE_1 = 'file_1.txt';

    public const ZIP_FILE_2 = 'file_2.txt';

    public const ZIP_SECRET_1 = 'secret.notyours';

    public const ZIP_SECRET_2 = 'secret.notmine';

    public const ZIP_NAME = 'dotclear';

    public const ZIP_EXCLUDE = '#(^|/)(__MACOSX|\.svn|\.hg.*|\.git.*|\.DS_Store|\.directory|Thumbs\.db)(/|$)#';

    private static function fillFile(string $filename, int $timeOffset = 0): void
    {
        $fp = fopen($filename, 'wb');
        if ($fp !== false) {
            fwrite($fp, (string) file_get_contents(__FILE__));
            fclose($fp);
        }
        touch($filename, time() - $timeOffset);
        clearstatcache(true, $filename);
    }

    public static function prepareTests(string $rootzip): void
    {
        // Create a folder with two files and a sub-folder with the two same files inside in the tmp directory
        if (!is_dir($rootzip)) {
            @mkdir($rootzip);
            clearstatcache(true, $rootzip);
        }
        if (is_dir($rootzip)) {
            self::fillFile(implode(DIRECTORY_SEPARATOR, [$rootzip, self::ZIP_FILE_1]), 0);      // Now
            self::fillFile(implode(DIRECTORY_SEPARATOR, [$rootzip, self::ZIP_FILE_2]), 3600);   // 1 hour before
            self::fillFile(implode(DIRECTORY_SEPARATOR, [$rootzip, self::ZIP_SECRET_1]), 0);     // Now

            $subfolder = implode(DIRECTORY_SEPARATOR, [$rootzip, self::ZIP_SUBFOLDER]);
            if (!is_dir($subfolder)) {
                @mkdir($subfolder);
                clearstatcache(true, $subfolder);
            }
            if (is_dir($subfolder)) {
                self::fillFile(implode(DIRECTORY_SEPARATOR, [$subfolder, self::ZIP_FILE_1]), 3600 * 24);    // 1 day before
                self::fillFile(implode(DIRECTORY_SEPARATOR, [$subfolder, self::ZIP_FILE_2]), 3600 * 36);    // 1.5 day before
                self::fillFile(implode(DIRECTORY_SEPARATOR, [$subfolder, self::ZIP_SECRET_2]), 0);            // Now
            }
        }
    }

    private function openArchive(string $archive, mixed &$fp): \Dotclear\Helper\File\Zip\Zip|null
    {
        $fp = @fopen($archive, 'wb');
        if ($fp === false) {
            return null;
        }

        return new \Dotclear\Helper\File\Zip\Zip($fp);
    }

    private function closeArchive(\Dotclear\Helper\File\Zip\Zip $zip, mixed $fp, bool $write = false): void
    {
        if ($write) {
            $zip->write();
        }
        $this->assertIsResource($fp);
        fclose($fp);
        $zip->close();
    }

    protected function setUp(): void
    {
        // Executed *before each* test method.
        $rootzip = implode(DIRECTORY_SEPARATOR, [realpath(sys_get_temp_dir()), self::ZIP_FOLDER]);
        self::prepareTests($rootzip);
    }

    public function testLegacy(): void
    {
        $rootzip = implode(DIRECTORY_SEPARATOR, [realpath(sys_get_temp_dir()), self::ZIP_FOLDER]);
        $archive = implode(DIRECTORY_SEPARATOR, [realpath(sys_get_temp_dir()), self::ZIP_FOLDER . '-' . self::ZIP_LEGACY]);

        // Create archive
        $fp  = null;
        $zip = $this->openArchive($archive, $fp);

        if ($zip instanceof \Dotclear\Helper\File\Zip\Zip) {
            $zip->addExclusion('/(notmine|notyours)$/');
            $zip->addExclusion(self::ZIP_EXCLUDE);
            $zip->addDirectory($rootzip, self::ZIP_NAME, true);

            // Close archive
            $this->closeArchive($zip, $fp, true);
        }

        clearstatcache(true, $archive);
        $sts = @stat($archive);

        $ret = $sts;
        if ((bool) $ret) {
            $sts = $sts['mtime'];
        }

        $this->assertNotFalse(
            $ret
        );
        $this->assertGreaterThan(
            0,
            $sts
        );
        $this->assertNotNull(
            $zip
        );

        $spl = new SplFileInfo($archive);

        $this->assertGreaterThan(
            0,
            $spl->getSize()
        );
    }

    public function testStreamLegacy(): void
    {
        $rootzip = implode(DIRECTORY_SEPARATOR, [realpath(sys_get_temp_dir()), self::ZIP_FOLDER]);

        ob_start();

        // Create archive
        $fp  = null;
        $zip = $this->openArchive('php://output', $fp);

        if ($zip instanceof \Dotclear\Helper\File\Zip\Zip) {
            $zip->addExclusion('/(notmine|notyours)$/');
            $zip->addExclusion(self::ZIP_EXCLUDE);
            $zip->addDirectory($rootzip, self::ZIP_NAME, true);

            // Close archive
            $this->closeArchive($zip, $fp, true);
        }

        $content = ob_get_contents();
        ob_end_clean();

        $this->assertNotSame(
            '',
            $content
        );
    }
}
