<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class AutoloaderTest extends TestCase
{
    public function testSingletonAndDuplicateConstruction(): void
    {
        $autoloader = Autoloader::me();

        $this->assertSame($autoloader, Autoloader::me());
        $this->assertSame('', $autoloader->getRootPrefix());
        $this->assertSame('', $autoloader->getRootBaseDir());

        try {
            new Autoloader();
            $this->fail('Expected a second autoloader instance to be rejected.');
        } catch (Exception $exception) {
            $this->assertSame('Autoloader can not be loaded twice.', $exception->getMessage());
            $this->assertSame(500, $exception->getCode());
        }
    }

    public function testNamespaceRegistrationWithRootConfiguration(): void
    {
        $autoloader       = Autoloader::me();
        $rootPrefix       = new ReflectionProperty(Autoloader::class, 'root_prefix');
        $rootBaseDir      = new ReflectionProperty(Autoloader::class, 'root_base_dir');
        $originalPrefix   = $rootPrefix->getValue($autoloader);
        $originalBaseDir  = $rootBaseDir->getValue($autoloader);

        $rootPrefix->setValue($autoloader, 'Root\\');
        $rootBaseDir->setValue($autoloader, '/root/base/');
        try {
            $this->assertSame('Root\\', $autoloader->getRootPrefix());
            $this->assertSame('/root/base/', $autoloader->getRootBaseDir());

            $prefix = 'UnitRoot' . bin2hex(random_bytes(6));
            $autoloader->addNamespace($prefix, 'src');
            $this->assertSame(
                ['/root/base/src/'],
                $autoloader->getNamespaces()['Root\\' . $prefix . '\\']
            );
        } finally {
            $rootPrefix->setValue($autoloader, $originalPrefix);
            $rootBaseDir->setValue($autoloader, $originalBaseDir);
        }
    }

    public function testNormalizeAndQualifyNamespace(): void
    {
        $autoloader = Autoloader::me();

        $this->assertSame('Example\\', $autoloader->normalizePrefix('\\example\\'));
        $this->assertSame(
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            $autoloader->normalizeBaseDir(sys_get_temp_dir())
        );
        $this->assertSame('Dotclear\\Helper\\', $autoloader->qualifyNamespace('Dotclear\\\\Helper!?'));
        $this->assertNull($autoloader->qualifyNamespace('!?'));
    }

    public function testNamespaceRegistrationOrderAndDeduplication(): void
    {
        $autoloader = Autoloader::me();
        $prefix     = 'UnitAutoloader' . bin2hex(random_bytes(6));

        $autoloader->addNamespace($prefix, '/unit/first/');
        $autoloader->addNamespace($prefix, '/unit/first/');
        $autoloader->addNamespace($prefix, '/unit/second/');
        $autoloader->addNamespace($prefix, '/unit/preferred/', true);

        $this->assertSame(
            [
                '/unit/preferred' . DIRECTORY_SEPARATOR,
                '/unit/first' . DIRECTORY_SEPARATOR,
                '/unit/second' . DIRECTORY_SEPARATOR,
            ],
            $autoloader->getNamespaces()[$prefix . '\\']
        );
    }

    public function testLoadClassFromRegisteredNamespace(): void
    {
        $autoloader = Autoloader::me();
        $prefix     = 'UnitAutoloader' . bin2hex(random_bytes(6));
        $class      = 'LoadedClass' . bin2hex(random_bytes(6));
        $directory  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dotclear-autoloader-' . bin2hex(random_bytes(6));
        $first      = $directory . DIRECTORY_SEPARATOR . 'first';
        $second     = $directory . DIRECTORY_SEPARATOR . 'second';
        $nested     = $second . DIRECTORY_SEPARATOR . 'Sub';

        $this->assertTrue(mkdir($directory));
        $this->assertTrue(mkdir($first));
        $this->assertTrue(mkdir($second));
        $this->assertTrue(mkdir($nested));

        $file = $nested . DIRECTORY_SEPARATOR . $class . '.php';
        file_put_contents($file, '<?php namespace ' . $prefix . '\\Sub; class ' . $class . ' {}');

        $autoloader->addNamespace($prefix, $first);
        $autoloader->addNamespace($prefix, $second);

        $loadsBefore    = $autoloader->getLoadsCount();
        $requestsBefore = $autoloader->getRequestsCount();

        try {
            $autoloader->loadClass($prefix . '\\Sub\\' . $class);

            $this->assertTrue(class_exists($prefix . '\\Sub\\' . $class, false));
            $this->assertSame($loadsBefore + 1, $autoloader->getLoadsCount());
            $this->assertSame($requestsBefore + 1, $autoloader->getRequestsCount());
        } finally {
            unlink($file);
            rmdir($nested);
            rmdir($second);
            rmdir($first);
            rmdir($directory);
        }
    }

    public function testMissingClassIncrementsOnlyRequestCount(): void
    {
        $autoloader     = Autoloader::me();
        $loadsBefore    = $autoloader->getLoadsCount();
        $requestsBefore = $autoloader->getRequestsCount();
        $prefix         = 'Unregistered' . bin2hex(random_bytes(6));
        $directory      = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dotclear-autoloader-' . bin2hex(random_bytes(6));
        $this->assertTrue(mkdir($directory));

        $autoloader->addNamespace($prefix, $directory);

        try {
            $autoloader->loadClass($prefix . '\\MissingClass');
            $autoloader->loadClass('MissingClassWithoutNamespace');

            $this->assertSame($loadsBefore, $autoloader->getLoadsCount());
            $this->assertSame($requestsBefore + 2, $autoloader->getRequestsCount());
        } finally {
            rmdir($directory);
        }
    }
}
