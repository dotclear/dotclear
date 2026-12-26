<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper;

use Dotclear\Helper\Clearbricks;
use Dotclear\Helper\File\Files;
use Exception;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Clearbricks is a singleton which defines a constant and registers an autoloader,
 * so each test runs in a separate process.
 */
class ClearbricksTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'clearbricks-unit-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o777, true);
    }

    protected function tearDown(): void
    {
        if ($this->root !== '' && is_dir($this->root)) {
            Files::deltree($this->root);
        }
    }

    /**
     * Write a PHP file defining a global class with a unique name
     *
     * @return array{0: string, 1: string}  class name, file path
     */
    private function createClassFile(string $prefix = 'ClearbricksUnitTest'): array
    {
        $class = $prefix . bin2hex(random_bytes(6));
        $file  = $this->root . DIRECTORY_SEPARATOR . $class . '.php';
        file_put_contents($file, '<?php class ' . $class . ' { public function hello(): string { return "hello"; } }');

        return [$class, $file];
    }

    #[RunInSeparateProcess]
    public function testLib(): void
    {
        $this->assertFalse(defined('CLEARBRICKS_VERSION'));

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();

        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame($lib, Clearbricks::lib());
        $this->assertSame('2.0', constant('CLEARBRICKS_VERSION'));
    }

    #[RunInSeparateProcess]
    public function testConstructorRegistersLegacyFormClasses(): void
    {
        $lib = new Clearbricks();

        $legacy = implode(DIRECTORY_SEPARATOR, [dirname(__DIR__, 4), 'src', 'Helper', 'Html', 'Form', 'Legacy.php']);

        $this->assertSame(['form', 'formSelectOption'], array_keys($lib->stack));
        $this->assertSame(realpath($legacy), realpath($lib->stack['form']));
        $this->assertSame(realpath($legacy), realpath($lib->stack['formSelectOption']));

        // lib() returns the instance created with new
        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame($lib, Clearbricks::lib());
    }

    #[RunInSeparateProcess]
    public function testConstructorTwice(): void
    {
        // @phpstan-ignore staticMethod.deprecated
        Clearbricks::lib();

        $this->expectException(Exception::class);
        $this->expectExceptionMessageIsOrContains('Library can not be loaded twice.');
        $this->expectExceptionCode(500);

        new Clearbricks();
    }

    #[RunInSeparateProcess]
    public function testAutoload(): void
    {
        [$class, $file] = $this->createClassFile();

        $this->assertFalse(class_exists($class, false));

        // @phpstan-ignore method.deprecated, staticMethod.deprecated
        Clearbricks::lib()->autoload([$class => $file]);

        // @phpstan-ignore staticMethod.deprecated
        $this->assertSame($file, Clearbricks::lib()->stack[$class]);
        $this->assertFalse(class_exists($class, false));

        // Class is loaded on first use by the registered autoloader
        $this->assertTrue(class_exists($class));

        $instance = new $class();
        $this->assertTrue(method_exists($instance, 'hello'));
        $this->assertSame('hello', $instance->hello());
    }

    #[RunInSeparateProcess]
    public function testAddSeveralClasses(): void
    {
        [$first, $first_file]   = $this->createClassFile();
        [$second, $second_file] = $this->createClassFile();

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();
        // @phpstan-ignore method.deprecated
        $lib->add([
            $first  => $first_file,
            $second => $second_file,
        ]);

        // Existing entries are kept
        $this->assertSame(['form', 'formSelectOption', $first, $second], array_keys($lib->stack));

        $this->assertTrue(class_exists($first));
        $this->assertTrue(class_exists($second));
    }

    #[RunInSeparateProcess]
    public function testAddOverridesExistingClass(): void
    {
        [$class, $file] = $this->createClassFile();

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();
        // @phpstan-ignore method.deprecated
        $lib->add([$class => $this->root . DIRECTORY_SEPARATOR . 'other.php']);
        // @phpstan-ignore method.deprecated
        $lib->add([$class => $file]);

        // Last given file wins
        $this->assertSame($file, $lib->stack[$class]);
        $this->assertTrue(class_exists($class));
    }

    #[RunInSeparateProcess]
    public function testLoadClass(): void
    {
        [$class, $file] = $this->createClassFile();

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();
        // @phpstan-ignore method.deprecated
        $lib->add([$class => $file]);

        // Direct call, without autoloader
        $lib->loadClass($class);

        $this->assertTrue(class_exists($class, false));

        // A second call does nothing (require_once)
        $lib->loadClass($class);

        $this->assertTrue(class_exists($class, false));
    }

    #[RunInSeparateProcess]
    public function testLoadClassUnknown(): void
    {
        // @phpstan-ignore staticMethod.deprecated
        $lib    = Clearbricks::lib();
        $before = get_declared_classes();

        $lib->loadClass('ClearbricksUnitTestUnknownClass');

        $this->assertSame($before, get_declared_classes());
        $this->assertFalse(class_exists('ClearbricksUnitTestUnknownClass'));
    }

    #[RunInSeparateProcess]
    public function testLoadClassWithMissingFile(): void
    {
        $class = 'ClearbricksUnitTestMissing' . bin2hex(random_bytes(6));

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();
        // @phpstan-ignore method.deprecated
        $lib->add([$class => $this->root . DIRECTORY_SEPARATOR . 'missing.php']);

        // Missing file is silently ignored (no warning, no error)
        $lib->loadClass($class);

        $this->assertFalse(class_exists($class));
    }

    #[RunInSeparateProcess]
    public function testLoadClassWithDirectory(): void
    {
        $class = 'ClearbricksUnitTestDirectory' . bin2hex(random_bytes(6));
        mkdir($this->root . DIRECTORY_SEPARATOR . $class . '.php');

        // @phpstan-ignore staticMethod.deprecated
        $lib = Clearbricks::lib();
        // @phpstan-ignore method.deprecated
        $lib->add([$class => $this->root . DIRECTORY_SEPARATOR . $class . '.php']);

        // Only regular files are loaded
        $lib->loadClass($class);

        $this->assertFalse(class_exists($class));
    }
}
