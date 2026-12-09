<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Container;

use Dotclear\Exception\ContextException;
use Dotclear\Helper\Container\Container;
use Dotclear\Helper\Container\ContainerException;
use Dotclear\Helper\Container\ContainerExceptionInterface;
use Dotclear\Helper\Container\ContainerInterface;
use Dotclear\Helper\Container\Factory;
use Dotclear\Helper\Container\NotFoundException;
use Dotclear\Helper\Container\NotFoundExceptionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Throwable;

class ContainerInterfacesTestContainer extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces';

    public const CONTAINER_SINGLETON = false;
}

class ContainerInterfacesTestSingleton extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces_singleton';
}

class ContainerInterfacesTestCounted extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces_counted';

    public const CONTAINER_SINGLETON = false;
}

class ContainerInterfacesTestCountedUnknown extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces_counted_unknown';

    public const CONTAINER_SINGLETON = false;
}

class ContainerInterfacesTestIsolated extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces_isolated';

    public const CONTAINER_SINGLETON = false;
}

class ContainerInterfacesTestFresh extends Container
{
    public const CONTAINER_ID = 'unit_container_interfaces_fresh';

    public const CONTAINER_SINGLETON = false;
}

abstract class ContainerInterfacesTestNotInstantiable
{
}

/**
 * PSR-11 like interfaces of the container helper
 */
class ContainerInterfacesTest extends TestCase
{
    /**
     * @param   class-string    $interface
     */
    #[DataProvider('dataProviderInterfaces')]
    public function testIsInterface(string $interface): void
    {
        $this->assertTrue((new ReflectionClass($interface))->isInterface());
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function dataProviderInterfaces(): array
    {
        return [
            'ContainerInterface'          => [ContainerInterface::class],
            'ContainerExceptionInterface' => [ContainerExceptionInterface::class],
            'NotFoundExceptionInterface'  => [NotFoundExceptionInterface::class],
        ];
    }

    public function testExceptionInterfacesHierarchy(): void
    {
        // Exception interfaces are throwable (PSR-11)
        $this->assertContains(Throwable::class, (new ReflectionClass(ContainerExceptionInterface::class))->getInterfaceNames());

        $notFound = (new ReflectionClass(NotFoundExceptionInterface::class))->getInterfaceNames();
        $this->assertContains(ContainerExceptionInterface::class, $notFound);
        $this->assertContains(Throwable::class, $notFound);
    }

    public function testContainerInterfaceConstants(): void
    {
        $interface = new ReflectionClass(ContainerInterface::class);

        $this->assertSame('undefined', $interface->getConstant('CONTAINER_ID'));
        $this->assertTrue($interface->getConstant('CONTAINER_SINGLETON'));

        // Container keeps interface default values, child containers may override them
        $container = new ReflectionClass(Container::class);

        $this->assertSame('undefined', $container->getConstant('CONTAINER_ID'));
        $this->assertTrue($container->getConstant('CONTAINER_SINGLETON'));

        $child = new ReflectionClass(ContainerInterfacesTestContainer::class);

        $this->assertSame('unit_container_interfaces', $child->getConstant('CONTAINER_ID'));
        $this->assertFalse($child->getConstant('CONTAINER_SINGLETON'));
    }

    /**
     * @param   class-string        $class
     * @param   list<class-string>  $implemented
     * @param   list<class-string>  $notImplemented
     */
    #[DataProvider('dataProviderImplementations')]
    public function testImplementations(string $class, array $implemented, array $notImplemented): void
    {
        $interfaces = (new ReflectionClass($class))->getInterfaceNames();

        foreach ($implemented as $interface) {
            $this->assertContains($interface, $interfaces, $class . ' should implement ' . $interface);
        }

        foreach ($notImplemented as $interface) {
            $this->assertNotContains($interface, $interfaces, $class . ' should not implement ' . $interface);
        }
    }

    /**
     * @return array<string, array{0: class-string, 1: list<class-string>, 2: list<class-string>}>
     */
    public static function dataProviderImplementations(): array
    {
        return [
            'Container' => [
                Container::class,
                [ContainerInterface::class],
                [ContainerExceptionInterface::class, NotFoundExceptionInterface::class],
            ],
            'Child container' => [
                ContainerInterfacesTestContainer::class,
                [ContainerInterface::class],
                [],
            ],
            'ContainerException' => [
                ContainerException::class,
                [ContainerExceptionInterface::class, Throwable::class],
                [NotFoundExceptionInterface::class, ContainerInterface::class],
            ],
            'NotFoundException' => [
                NotFoundException::class,
                [NotFoundExceptionInterface::class, ContainerExceptionInterface::class, Throwable::class],
                [ContainerInterface::class],
            ],
        ];
    }

    public function testContainerUsedThroughInterface(): void
    {
        $factory = new Factory(ContainerInterfacesTestContainer::CONTAINER_ID);
        $factory->set('callback', static fn (): string => 'value');

        $use = static fn (ContainerInterface $container): array => [
            $container->has('callback'),
            $container->has('missing'),
            $container->get('callback'),
            array_keys($container->dump()),
        ];

        $this->assertSame([true, false, 'value', ['callback']], $use(new ContainerInterfacesTestContainer($factory)));
    }

    public function testUnknownServiceCaughtByInterface(): void
    {
        $container = new ContainerInterfacesTestContainer(new Factory(ContainerInterfacesTestContainer::CONTAINER_ID));

        try {
            $container->get('missing');
            $this->fail('Expected an undefined service to be rejected');
        } catch (NotFoundExceptionInterface $notFoundException) {
            $this->assertInstanceOf(NotFoundException::class, $notFoundException);
            $this->assertInstanceOf(ContainerExceptionInterface::class, $notFoundException);
            $this->assertSame('Call to undefined factory service missing', $notFoundException->getMessage());
        }

        // A caller may also catch any container error with the parent interface
        try {
            $container->get('missing');
            $this->fail('Expected an undefined service to be rejected');
        } catch (ContainerExceptionInterface $containerException) {
            $this->assertInstanceOf(NotFoundExceptionInterface::class, $containerException);
        }
    }

    /**
     * Errors on known but invalid services are container errors, not "not found" errors
     */
    #[DataProvider('dataProviderInvalidServices')]
    public function testInvalidServiceCaughtByInterface(string $service, string $alias, string $message): void
    {
        $factory = new Factory(ContainerInterfacesTestContainer::CONTAINER_ID);
        $factory->set($service, $alias);

        $container = new ContainerInterfacesTestContainer($factory);

        try {
            $container->get($service);
            $this->fail('Expected an invalid service definition to be rejected');
        } catch (ContainerExceptionInterface $containerException) {
            $this->assertInstanceOf(ContainerException::class, $containerException);
            $this->assertNotInstanceOf(NotFoundExceptionInterface::class, $containerException);
            $this->assertSame($message, $containerException->getMessage());
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function dataProviderInvalidServices(): array
    {
        return [
            'missing class' => [
                'missing-class',
                'ContainerInterfacesTestMissingClass',
                'Call to undefined factory service ContainerInterfacesTestMissingClass',
            ],
            'not instantiable class' => [
                'abstract',
                ContainerInterfacesTestNotInstantiable::class,
                'Call to undefined factory service ' . ContainerInterfacesTestNotInstantiable::class . ' argument ' . ContainerInterfacesTestNotInstantiable::class,
            ],
        ];
    }

    public function testWrongFactoryCaughtByInterface(): void
    {
        try {
            new ContainerInterfacesTestContainer(new Factory('wrong-container-id'));
            $this->fail('Expected a factory ID mismatch to be rejected');
        } catch (ContainerExceptionInterface $containerException) {
            $this->assertInstanceOf(ContainerException::class, $containerException);
            $this->assertNotInstanceOf(NotFoundExceptionInterface::class, $containerException);
            $this->assertSame('Container is loaded with wrong factory.', $containerException->getMessage());
        }
    }

    public function testSingletonWatchdog(): void
    {
        new ContainerInterfacesTestSingleton(new Factory(ContainerInterfacesTestSingleton::CONTAINER_ID));

        try {
            new ContainerInterfacesTestSingleton(new Factory(ContainerInterfacesTestSingleton::CONTAINER_ID));
            $this->fail('Expected a second singleton container to be rejected');
        } catch (ContextException $contextException) {
            $this->assertSame('ContainerInterfacesTestSingleton can not be started twice.', $contextException->getMessage());

            // As documented in Container::__construct(), the singleton watchdog error is a context error,
            // not a container error: it can not be caught with the PSR-11 interfaces.
            $this->assertNotInstanceOf(ContainerExceptionInterface::class, $contextException);
            $this->assertNotInstanceOf(NotFoundExceptionInterface::class, $contextException);
        }
    }

    public function testServicesCount(): void
    {
        $factory = new Factory(ContainerInterfacesTestCounted::CONTAINER_ID);
        $factory->set('first', static fn (): object => new \stdClass());
        $factory->set('second', static fn (): object => new \stdClass());

        $container = new ContainerInterfacesTestCounted($factory);

        [$count, $errors] = $this->callAndCatchErrors(static function () use ($container): array {
            $container->get('first');
            $container->get('first');   // already instanciated service is also counted
            $container->get('second');

            return ContainerInterfacesTestCounted::getServicesCount();
        });

        $this->assertSame([], $errors);
        $this->assertSame(['first' => 2, 'second' => 1], $count);

        // Same result through the interface, from an instance
        $use = static fn (ContainerInterface $container): array => $container::getServicesCount();

        $this->assertSame(['first' => 2, 'second' => 1], $use($container));
    }

    public function testServicesCountWithUnknownService(): void
    {
        $container = new ContainerInterfacesTestCountedUnknown(new Factory(ContainerInterfacesTestCountedUnknown::CONTAINER_ID));

        try {
            $container->get('missing');
            $this->fail('Expected an undefined service to be rejected');
        } catch (NotFoundExceptionInterface) {
            // Request of an unknown service is counted before the exception is thrown
            $this->assertSame(['missing' => 1], ContainerInterfacesTestCountedUnknown::getServicesCount());
        }
    }

    public function testServicesCountIsolatedByContainer(): void
    {
        $factory = new Factory(ContainerInterfacesTestIsolated::CONTAINER_ID);
        $factory->set('service', static fn (): object => new \stdClass());

        $container = new ContainerInterfacesTestIsolated($factory);
        $container->get('service');

        $this->assertSame(['service' => 1], ContainerInterfacesTestIsolated::getServicesCount());

        // Other containers do not see these requests
        $this->assertArrayNotHasKey('service', ContainerInterfacesTestFresh::getServicesCount());
    }

    public function testServicesCountFreshContainer(): void
    {
        [$count, $errors] = $this->callAndCatchErrors(static function (): array {
            // Container class never instanciated
            $before = ContainerInterfacesTestFresh::getServicesCount();

            // Container instanciated, but no service requested
            new ContainerInterfacesTestFresh(new Factory(ContainerInterfacesTestFresh::CONTAINER_ID));

            return [$before, ContainerInterfacesTestFresh::getServicesCount()];
        });

        $this->assertSame([], $errors);
        $this->assertSame([[], []], $count);
    }

    public function testServicesCountBaseContainer(): void
    {
        // Base container ID ("undefined") is never used by a factory in tests
        [$count, $errors] = $this->callAndCatchErrors(static fn (): array => Container::getServicesCount());

        $this->assertSame([], $errors);
        $this->assertSame([], $count);
    }

    /**
     * Call a function and catch PHP errors (warnings, notices, deprecations) it emits
     *
     * @param   callable(): array<mixed>    $callback
     *
     * @return  array{0: array<mixed>, 1: list<string>}
     */
    private function callAndCatchErrors(callable $callback): array
    {
        $errors = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$errors): bool {
            $errors[] = $errstr;

            return true;
        });

        try {
            $result = $callback();
        } finally {
            restore_error_handler();
        }

        return [$result, $errors];
    }
}
