<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\WebAuthn\Exception;

use Dotclear\Helper\WebAuthn\Exception\CertificatesException;
use Dotclear\Helper\WebAuthn\Exception\RequirementException;
use Dotclear\Helper\WebAuthn\Exception\StoreException;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * WebAuthn exceptions which are not covered by other WebAuthn tests
 */
class ExceptionTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<CertificatesException|RequirementException|StoreException>, 1: string}>
     */
    public static function dataProviderExceptions(): array
    {
        return [
            'certificates' => [CertificatesException::class, 'Invalid certificate'],
            'requirement'  => [RequirementException::class, 'Invalid installation requirements'],
            'store'        => [StoreException::class, 'Invalid store query'],
        ];
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testInheritance(string $class, string $message): void
    {
        $exception = new $class();

        $this->assertInstanceOf(Throwable::class, $exception);
        // Direct child of Exception
        $this->assertSame(Exception::class, get_parent_class($exception));
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testDefaults(string $class, string $message): void
    {
        $exception = new $class();

        $this->assertSame($message, $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testMessageAndCode(string $class, string $message): void
    {
        $exception = new $class('Custom message', 42);

        $this->assertSame('Custom message', $exception->getMessage());
        $this->assertSame(42, $exception->getCode());
        $this->assertNull($exception->getPrevious());
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testEmptyMessage(string $class, string $message): void
    {
        // An explicit empty message replaces the default one
        $exception = new $class('');

        $this->assertSame('', $exception->getMessage());
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testPrevious(string $class, string $message): void
    {
        $previous  = new RuntimeException('Previous', 7);
        $exception = new $class('Wrapped', 500, $previous);

        $this->assertSame('Wrapped', $exception->getMessage());
        $this->assertSame(500, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testPreviousWithDefaultMessage(string $class, string $message): void
    {
        $previous  = new RuntimeException('Previous');
        $exception = new $class(previous: $previous);

        $this->assertSame($message, $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
    }

    /**
     * @param   class-string<CertificatesException|RequirementException|StoreException>   $class
     */
    #[DataProvider('dataProviderExceptions')]
    public function testThrow(string $class, string $message): void
    {
        $this->expectException($class);
        $this->expectExceptionMessage($message);
        $this->expectExceptionCode(0);

        throw new $class();
    }
}
