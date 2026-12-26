<?php

declare(strict_types=1);

namespace Dotclear\Helper\File\Image {
    use Closure;
    use GdImage;

    // Holds the mock callback

    if (!\class_exists(\Dotclear\Helper\File\Image\FunctionExistsMock::class)) {
        function function_exists(string $function): bool
        {
            return FunctionExistsMock::$callback instanceof Closure
                ? (FunctionExistsMock::$callback)($function)
                : \function_exists($function); // fallback to real function
        }
    }

    function header(string $header, bool $replace = true, int $response_code = 0): void
    {
        if (HeaderMock::$callback instanceof Closure) {
            (HeaderMock::$callback)($header, $replace, $response_code);
        } else {
            \header($header, $replace, $response_code); // fallback to real function
        }
    }

    /**
     * @param  resource|string|null  $file
     */
    function imagepng(GdImage $image, mixed $file = null, int $quality = -1, int $filters = -1): bool
    {
        return ImagePngMock::$callback instanceof Closure
            ? (ImagePngMock::$callback)($image, $file, $quality, $filters)
            : \imagepng($image, $file, $quality, $filters); // fallback to real function
    }

    /**
     * @param  resource|string|null  $file
     */
    function imagejpeg(GdImage $image, mixed $file = null, int $quality = -1): bool
    {
        return ImageJpegMock::$callback instanceof Closure
            ? (ImageJpegMock::$callback)($image, $file, $quality)
            : \imagejpeg($image, $file, $quality); // fallback to real function
    }

    /**
     * @param  resource|string|null  $file
     */
    function imagegif(GdImage $image, mixed $file = null): bool
    {
        return ImageGifMock::$callback instanceof Closure
            ? (ImageGifMock::$callback)($image, $file)
            : \imagegif($image, $file); // fallback to real function
    }

    /**
     * @param  resource|string|null  $file
     */
    function imagewebp(GdImage $image, mixed $file = null, int $quality = -1): bool
    {
        return ImageWebpMock::$callback instanceof Closure
            ? (ImageWebpMock::$callback)($image, $file, $quality)
            : \imagewebp($image, $file, $quality); // fallback to real function
    }

    /**
     * @param  resource|string|null  $file
     */
    function imageavif(GdImage $image, mixed $file = null, int $quality = -1, int $speed = -1): bool
    {
        return ImageAvifMock::$callback instanceof Closure
            ? (ImageAvifMock::$callback)($image, $file, $quality, $speed)
            : \imageavif($image, $file, $quality, $speed); // fallback to real function
    }

    if (!\class_exists(\Dotclear\Helper\File\Image\FunctionExistsMock::class)) {
        final class FunctionExistsMock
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

    final class HeaderMock
    {
        /**
         * @var null|Closure(string, bool, int): void
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(string, bool, int): void  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class ImagePngMock
    {
        /**
         * @var null|Closure(GdImage, resource|string|null, int, int): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(GdImage, resource|string|null, int, int): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class ImageJpegMock
    {
        /**
         * @var null|Closure(GdImage, resource|string|null, int): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(GdImage, resource|string|null, int): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class ImageGifMock
    {
        /**
         * @var null|Closure(GdImage, resource|string|null): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(GdImage, resource|string|null): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class ImageWebpMock
    {
        /**
         * @var null|Closure(GdImage, resource|string|null, int): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(GdImage, resource|string|null, int): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }

    final class ImageAvifMock
    {
        /**
         * @var null|Closure(GdImage, resource|string|null, int, int): bool
         */
        public static ?Closure $callback = null;

        /**
         * @param  null|Closure(GdImage, resource|string|null, int, int): bool  $callback
         */
        public static function set(?Closure $callback): void
        {
            self::$callback = $callback;
        }
    }
}

namespace Dotclear\Tests\Helper\File\Image {
    use Exception;

    use Dotclear\Helper\File\Image\FunctionExistsMock;
    use Dotclear\Helper\File\Image\HeaderMock;
    use Dotclear\Helper\File\Image\ImageAvifMock;
    use Dotclear\Helper\File\Image\ImageGifMock;
    use Dotclear\Helper\File\Image\ImageJpegMock;
    use Dotclear\Helper\File\Image\ImagePngMock;
    use Dotclear\Helper\File\Image\ImageWebpMock;
    use GdImage;
    use PHPUnit\Framework\Attributes\Depends;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use PHPUnit\Framework\TestCase;

    #[RunTestsInSeparateProcesses]
    class ImageToolsTest extends TestCase
    {
        /**
         * @var string Fixtures root folder
         */
        private string $root;

        protected function setUp(): void
        {
            $this->root = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', '..', '..', 'fixtures', 'src', 'Helper', 'Image']));
        }

        public function testPng(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.png']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Mock header()
            HeaderMock::set(function (string $header, bool $replace = true, int $response_code = 0): void {
                $this->assertContains(
                    $header,
                    [
                        'Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
                        'Content-type: image/png',
                    ]
                );
            });

            // Mock imagepng()
            ImagePngMock::set(
                /**
                 * @param  resource|string|null  $file
                 */
                function (GdImage $image, mixed $file = null, int $quality = -1, int $filters = -1): bool {
                    $file ??= implode(DIRECTORY_SEPARATOR, [$this->root, 'output.png']);

                    return \imagepng($image, $file, $quality, $filters);
                }
            );

            $this->assertTrue(
                $tool->output('png', implode(DIRECTORY_SEPARATOR, [$this->root, 'file.png']))
            );
            $this->assertTrue(
                $tool->output('png')
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'file.png'])
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'output.png'])
            );

            $tool->close();

            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.png']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.png']));
            }
            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.png']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.png']));
            }

            // Unmock header() and imagepng()
            HeaderMock::set(null);
            ImagePngMock::set(null);
        }

        #[Depends('testPng')]
        public function testJpg(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Mock header()
            HeaderMock::set(function (string $header, bool $replace = true, int $response_code = 0): void {
                $this->assertContains(
                    $header,
                    [
                        'Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
                        'Content-type: image/jpeg',
                    ]
                );
            });

            // Mock imagejpeg()
            ImageJpegMock::set(
                /**
                 * @param  resource|string|null  $file
                 */
                function (GdImage $image, mixed $file = null, int $quality = -1): bool {
                    $file ??= implode(DIRECTORY_SEPARATOR, [$this->root, 'output.jpg']);

                    return \imagejpeg($image, $file, $quality);
                }
            );

            $this->assertTrue(
                $tool->output('jpg', implode(DIRECTORY_SEPARATOR, [$this->root, 'file.jpg']), 50)
            );
            $this->assertTrue(
                $tool->output('jpg', null, 50)
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'file.jpg'])
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'output.jpg'])
            );

            $tool->close();

            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.jpg']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.jpg']));
            }
            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.jpg']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.jpg']));
            }

            // Unmock header() and imagejpeg()
            HeaderMock::set(null);
            ImageJpegMock::set(null);
        }

        #[Depends('testJpg')]
        public function testGif(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.gif']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Mock header()
            HeaderMock::set(function (string $header, bool $replace = true, int $response_code = 0): void {
                $this->assertContains(
                    $header,
                    [
                        'Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
                        'Content-type: image/gif',
                    ]
                );
            });

            // Mock imagegif()
            ImageGifMock::set(
                /**
                 * @param  resource|string|null  $file
                 */
                function (GdImage $image, mixed $file = null): bool {
                    $file ??= implode(DIRECTORY_SEPARATOR, [$this->root, 'output.gif']);

                    return \imagegif($image, $file);
                }
            );

            $this->assertTrue(
                $tool->output('gif', implode(DIRECTORY_SEPARATOR, [$this->root, 'file.gif']))
            );
            $this->assertTrue(
                $tool->output('gif')
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'file.gif'])
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'output.gif'])
            );

            $tool->close();

            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.gif']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.gif']));
            }
            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.gif']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.gif']));
            }

            // Unmock header() and imagegif()
            HeaderMock::set(null);
            ImageGifMock::set(null);
        }

        #[Depends('testGif')]
        public function testWebp(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.webp']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Mock header()
            HeaderMock::set(function (string $header, bool $replace = true, int $response_code = 0): void {
                $this->assertContains(
                    $header,
                    [
                        'Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
                        'Content-type: image/webp',
                    ]
                );
            });

            // Mock imagewebp()
            ImageWebpMock::set(
                /**
                 * @param  resource|string|null  $file
                 */
                function (GdImage $image, mixed $file = null, int $quality = -1): bool {
                    $file ??= implode(DIRECTORY_SEPARATOR, [$this->root, 'output.webp']);

                    return \imagewebp($image, $file, $quality);
                }
            );

            $this->assertTrue(
                $tool->output('webp', implode(DIRECTORY_SEPARATOR, [$this->root, 'file.webp']), 90)
            );
            $this->assertTrue(
                $tool->output('webp', null, 90)
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'file.webp'])
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'output.webp'])
            );

            $tool->close();

            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.webp']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.webp']));
            }
            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.webp']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.webp']));
            }

            // Unmock header() and imagewebp()
            HeaderMock::set(null);
            ImageWebpMock::set(null);
        }

        #[Depends('testWebp')]
        public function testAvif(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.avif']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Mock header()
            HeaderMock::set(function (string $header, bool $replace = true, int $response_code = 0): void {
                $this->assertContains(
                    $header,
                    [
                        'Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
                        'Content-type: image/avif',
                    ]
                );
            });

            // Mock imageavif()
            ImageAvifMock::set(
                /**
                 * @param  resource|string|null  $file
                 */
                function (GdImage $image, mixed $file = null, int $quality = -1, int $speed = -1): bool {
                    $file ??= implode(DIRECTORY_SEPARATOR, [$this->root, 'output.avif']);

                    return \imageavif($image, $file, $quality, $speed);
                }
            );

            $this->assertTrue(
                $tool->output('avif', implode(DIRECTORY_SEPARATOR, [$this->root, 'file.avif']), 90)
            );
            $this->assertTrue(
                $tool->output('avif')
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'file.avif'])
            );
            $this->assertFileExists(
                implode(DIRECTORY_SEPARATOR, [$this->root, 'output.avif'])
            );

            $tool->close();

            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.avif']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'file.avif']));
            }
            if (file_exists(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.avif']))) {
                unlink(implode(DIRECTORY_SEPARATOR, [$this->root, 'output.avif']));
            }

            // Unmock header() and imageavif()
            HeaderMock::set(null);
            ImageAvifMock::set(null);
        }

        public function testBmp(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Unable to load image');

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.bmp']));
        }

        public function testUnknown(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('Image doest not exists');

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'unknown.jpg']));
        }

        public function testNoGD(): void
        {
            // Mock function_exists()
            FunctionExistsMock::set(fn (string $function): bool => $function === 'imagegd2' ? false : \function_exists($function));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('GD is not installed');

            new \Dotclear\Helper\File\Image\ImageTools();

            // Unmock function_exists()
            FunctionExistsMock::set(null);
        }

        public function testUninitializedOperations(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $this->assertNull($tool->getImage());
            $this->assertSame(0, $tool->getW());
            $this->assertSame(0, $tool->getH());
            $this->assertFalse($tool->output());
            $this->assertFalse($tool->rotate(90));
            $this->assertFalse($tool->flip(true, false));
            $this->assertFalse($tool->resize(10, 10));
            $tool->close();
        }

        public function testMemoryAllocationWithoutUsageFunction(): void
        {
            $limit = ini_get('memory_limit');
            $this->assertNotFalse(ini_set('memory_limit', '-1'));
            FunctionExistsMock::set(fn (string $function): bool => $function === 'memory_get_usage' ? false : \function_exists($function));

            try {
                (new ImageToolsTester())->allocate(1, 1);
            } finally {
                FunctionExistsMock::set(null);
                ini_set('memory_limit', $limit);
            }

            $this->assertSame($limit, ini_get('memory_limit'));
        }

        public function testUnsupportedOutputAndPixelResize(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertFalse($tool->output('unknown'));
            $this->assertFalse($tool->output('unknown', $this->root . DIRECTORY_SEPARATOR . 'unknown.png'));
            $this->assertFalse($tool->output('png', $this->root . DIRECTORY_SEPARATOR . 'missing' . DIRECTORY_SEPARATOR . 'image.png'));

            FunctionExistsMock::set(fn (string $function): bool => $function === 'imagewebp' ? false : \function_exists($function));

            try {
                $this->assertFalse($tool->output('webp'));
                $this->assertFalse($tool->output('webp', $this->root . DIRECTORY_SEPARATOR . 'unsupported.webp'));
            } finally {
                FunctionExistsMock::set(null);
            }

            $this->assertTrue($tool->resize('100px', '20px', 'force'));
            $this->assertSame(100, $tool->getW());
            $this->assertSame(20, $tool->getH());

            $tool->close();
        }

        #[Depends('testNoGD')]
        public function testWebpDisabled(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            // Mock function_exists()
            FunctionExistsMock::set(fn (string $function): bool => $function === 'imagecreatefromwebp' ? false : \function_exists($function));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('WebP image format not supported');

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.webp']));

            // Unmock function_exists()
            FunctionExistsMock::set(null);
        }

        #[Depends('testWebpDisabled')]
        public function testAvifDisabled(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            // Mock function_exists()
            FunctionExistsMock::set(fn (string $function): bool => $function === 'imagecreatefromavif' ? false : \function_exists($function));

            $this->expectException(Exception::class);
            $this->expectExceptionMessageIsOrContains('AVIF image format not supported');

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.avif']));

            // Unmock function_exists()
            FunctionExistsMock::set(null);
        }

        public function testResizeRatio(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(120, 32);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                32,
                $tool->getH()
            );
            $this->assertEquals(
                118,    // Ratio applied
                $tool->getW()
            );

            $tool->close();
        }

        public function testResizePercent(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize('50%', '50%');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                32,
                $tool->getH()
            );
            $this->assertEquals(
                120,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeCrop(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize('48', '48', 'crop');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                48,
                $tool->getH()
            );
            $this->assertEquals(
                48,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeForce(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(120, 32, 'force');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                32,
                $tool->getH()
            );
            $this->assertEquals(
                120,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeRatioWidth(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(100, 0);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                27,     // Ratio applied
                $tool->getH()
            );
            $this->assertEquals(
                100,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeRatioHeight(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(0, 28);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                28,
                $tool->getH()
            );
            $this->assertEquals(
                103,    // Ratio applied
                $tool->getW()
            );

            $tool->close();
        }

        public function testResizeRatioWidthForce(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(100, 0, 'force');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                27,     // Ratio applied
                $tool->getH()
            );
            $this->assertEquals(
                100,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeRatioHeightForce(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(0, 28, 'force');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                28,
                $tool->getH()
            );
            $this->assertEquals(
                103,    // Ratio applied
                $tool->getW()
            );

            $tool->close();
        }

        public function testResizeRatioWidthForceNotExpand(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(0, 480, 'force');
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,     // Ratio applied
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );
            $tool->close();
        }

        public function testResizeRatioNotExpand(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(0, 480);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,    // Ratio applied
                $tool->getW()
            );

            $tool->close();
        }

        public function testResizeRatioExpand(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->resize(0, 480, 'ratio', true);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                480,
                $tool->getH()
            );
            $this->assertEquals(
                1772,   // Ratio applied
                $tool->getW()
            );

            $tool->close();
        }

        public function testResizeLargeRatioExpand(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,    // Ratio = 3,69
                $tool->getW()
            );

            try {
                $tool->resize(800, 200, 'crop', true);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                200,
                $tool->getH()
            );
            $this->assertEquals(
                800,    // Ratio = 4
                $tool->getW()
            );

            $tool->close();
        }

        public function testRotate(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Rotate with multiple of 360°
            try {
                $tool->rotate(0);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->rotate(360);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->rotate(720);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Rotate 4 times by 90° step
            try {
                $tool->rotate(90);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                240,
                $tool->getH()
            );
            $this->assertEquals(
                65,
                $tool->getW()
            );

            try {
                $tool->rotate(90);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->rotate(90);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                240,
                $tool->getH()
            );
            $this->assertEquals(
                65,
                $tool->getW()
            );

            try {
                $tool->rotate(90);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->rotate(45);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                216,
                $tool->getH()
            );
            $this->assertEquals(
                216,
                $tool->getW()
            );

            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            try {
                $tool->rotate(315);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                216,
                $tool->getH()
            );
            $this->assertEquals(
                216,
                $tool->getW()
            );

            // PNG (to check transparency)
            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.png']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->rotate(45);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                216,
                $tool->getH()
            );
            $this->assertEquals(
                216,
                $tool->getW()
            );
        }

        public function testFlip(): void
        {
            $tool = new \Dotclear\Helper\File\Image\ImageTools();

            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            try {
                $tool->flip(false, false);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            try {
                $tool->flip(true, false);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            try {
                $tool->flip(false, true);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );

            // Reload original
            $tool->close();
            $tool->loadImage(implode(DIRECTORY_SEPARATOR, [$this->root, 'image.jpg']));

            try {
                $tool->flip(true, true);
            } catch (Exception) {
                $this->fail();
            }

            $this->assertEquals(
                65,
                $tool->getH()
            );
            $this->assertEquals(
                240,
                $tool->getW()
            );
        }
    }

    class ImageToolsTester extends \Dotclear\Helper\File\Image\ImageTools
    {
        public function allocate(int $width, int $height): void
        {
            $this->memoryAllocate($width, $height);
        }
    }
}
