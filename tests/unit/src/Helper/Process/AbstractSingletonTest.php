<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\Process;

use Dotclear\Exception\ContextException;
use Dotclear\Helper\Process\AbstractSingleton;
use PHPUnit\Framework\TestCase;

/*
 * Note: the singleton watchdog stack is static and private, it can not be reset.
 * So each test uses its own dedicated class.
 */

class AbstractSingletonFirstTester extends AbstractSingleton
{
    public function __construct()
    {
        $this->checkSingleton();
    }
}

class AbstractSingletonSecondTester extends AbstractSingleton
{
    public function __construct()
    {
        $this->checkSingleton();
    }
}

class AbstractSingletonChildTester extends AbstractSingletonSecondTester
{
}

class AbstractSingletonMethodTester extends AbstractSingleton
{
    public function start(): bool
    {
        $this->checkSingleton();

        return true;
    }
}

class AbstractSingletonTest extends TestCase
{
    public function testStartedTwice(): void
    {
        new AbstractSingletonFirstTester();

        $this->expectException(ContextException::class);
        $this->expectExceptionMessageIsOrContains('AbstractSingletonFirstTester can not be started twice.');
        $this->expectExceptionCode(553);

        new AbstractSingletonFirstTester();
    }

    public function testChildClassIsWatchedSeparately(): void
    {
        // The watchdog relies on static::class, so a child class has its own entry
        new AbstractSingletonSecondTester();
        new AbstractSingletonChildTester();

        $this->expectException(ContextException::class);
        $this->expectExceptionMessageIsOrContains('AbstractSingletonChildTester can not be started twice.');

        new AbstractSingletonChildTester();
    }

    public function testFromMethod(): void
    {
        $first  = new AbstractSingletonMethodTester();
        $second = new AbstractSingletonMethodTester();

        // Instanciation is free, only the method call is watched
        $this->assertTrue($first->start());

        $this->expectException(ContextException::class);
        $this->expectExceptionMessageIsOrContains('AbstractSingletonMethodTester can not be started twice.');

        $second->start();
    }
}
