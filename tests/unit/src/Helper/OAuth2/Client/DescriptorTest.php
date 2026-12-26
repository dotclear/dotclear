<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\OAuth2\Client;

use Dotclear\Helper\OAuth2\Client\Descriptor;
use Dotclear\Helper\OAuth2\Client\Exception\InvalidClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Concrete descriptor used to test the abstract Descriptor behaviour.
 */
class DescriptorTester extends Descriptor
{
    public const CONFIGURATION = [
        'name'    => '',
        'secret'  => '',
        'count'   => 0,
        'ratio'   => 0.0,
        'enabled' => false,
        'list'    => [],
    ];

    public const REQUIREMENTS = [
        'name',
    ];

    public const MUSTFILLED = [
        'secret',
        'list',
    ];
}

/**
 * Descriptor without any configuration.
 */
class DescriptorEmptyTester extends Descriptor
{
}

/**
 * Descriptor requiring a key which is filled only by MUSTFILLED and missing from CONFIGURATION.
 */
class DescriptorMissingKeyTester extends Descriptor
{
    public const CONFIGURATION = [
        'name' => '',
    ];

    public const MUSTFILLED = [
        'unknown',
    ];
}

class DescriptorTest extends TestCase
{
    public function testDefaults(): void
    {
        $descriptor = new DescriptorTester(['name' => 'test']);

        $this->assertSame([
            'name'    => 'test',
            'secret'  => '',
            'count'   => 0,
            'ratio'   => 0.0,
            'enabled' => false,
            'list'    => [],
        ], $descriptor->getConfiguration());
        $this->assertFalse($descriptor->isConfigured());
    }

    public function testFullConfiguration(): void
    {
        $config = [
            'name'    => 'test',
            'secret'  => 's3cr3t',
            'count'   => 42,
            'ratio'   => 1.5,
            'enabled' => true,
            'list'    => ['a', 'b'],
        ];
        $descriptor = new DescriptorTester($config);

        $this->assertSame($config, $descriptor->getConfiguration());
        $this->assertTrue($descriptor->isConfigured());
        $this->assertSame('test', $descriptor->get('name'));
        $this->assertSame(42, $descriptor->get('count'));
        $this->assertSame(1.5, $descriptor->get('ratio'));
        $this->assertTrue($descriptor->get('enabled'));
        $this->assertSame(['a', 'b'], $descriptor->get('list'));
    }

    public function testGetUnknownKey(): void
    {
        $descriptor = new DescriptorTester(['name' => 'test']);

        $this->assertNull($descriptor->get('unknown'));
    }

    public function testUnknownKeysAreDropped(): void
    {
        $descriptor = new DescriptorTester(['name' => 'test', 'extra' => 'value']);

        $this->assertNull($descriptor->get('extra'));
        $this->assertArrayNotHasKey('extra', $descriptor->getConfiguration());
    }

    /**
     * A value with a type different from the default one is ignored, the default value is kept.
     */
    #[DataProvider('dataProviderWrongType')]
    public function testWrongTypeIsIgnored(string $key, mixed $value, mixed $expected): void
    {
        $descriptor = new DescriptorTester(['name' => 'test', $key => $value]);

        $this->assertSame($expected, $descriptor->get($key));
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: mixed}>
     */
    public static function dataProviderWrongType(): array
    {
        return [
            'int for string'   => ['secret', 123, ''],
            'string for int'   => ['count', '42', 0],
            'float for int'    => ['count', 4.2, 0],
            'int for float'    => ['ratio', 1, 0.0],
            'int for bool'     => ['enabled', 1, false],
            'string for array' => ['list', 'a,b', []],
            'array for string' => ['secret', ['x'], ''],
            'null for string'  => ['secret', null, ''],
            'bool for string'  => ['secret', true, ''],
        ];
    }

    public function testMissingRequiredKeyThrows(): void
    {
        $this->expectException(InvalidClient::class);
        $this->expectExceptionMessageIsOrContains('name');

        new DescriptorTester(['secret' => 's3cr3t']);
    }

    public function testRequiredKeyWithWrongTypeThrows(): void
    {
        $this->expectException(InvalidClient::class);

        new DescriptorTester(['name' => 42]);
    }

    public function testRequiredKeyWithNullThrows(): void
    {
        $this->expectException(InvalidClient::class);

        new DescriptorTester(['name' => null]);
    }

    public function testRequiredKeyMayBeEmptyString(): void
    {
        // REQUIREMENTS only checks presence and type, not content
        $descriptor = new DescriptorTester(['name' => '']);

        $this->assertSame('', $descriptor->get('name'));
    }

    /**
     * @param array<string, mixed>  $config
     */
    #[DataProvider('dataProviderIsConfigured')]
    public function testIsConfigured(array $config, bool $expected): void
    {
        $descriptor = new DescriptorTester(['name' => 'test', ...$config]);

        $this->assertSame($expected, $descriptor->isConfigured());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function dataProviderIsConfigured(): array
    {
        return [
            'nothing filled'        => [[], false],
            'secret only'           => [['secret' => 'x'], false],
            'list only'             => [['list' => ['a']], false],
            'secret and list'       => [['secret' => 'x', 'list' => ['a']], true],
            'secret blank'          => [['secret' => '', 'list' => ['a']], false],
            'not mustfilled unused' => [['secret' => 'x', 'list' => ['a'], 'count' => 0], true],
        ];
    }

    public function testIsConfiguredWithZeroString(): void
    {
        // isConfigured() relies on empty(), so the string "0" is considered as not filled
        $descriptor = new DescriptorTester(['name' => 'test', 'secret' => '0', 'list' => ['a']]);

        $this->assertFalse($descriptor->isConfigured());
    }

    public function testEmptyDescriptor(): void
    {
        $descriptor = new DescriptorEmptyTester(['any' => 'value']);

        $this->assertSame([], $descriptor->getConfiguration());
        $this->assertNull($descriptor->get('any'));
        $this->assertTrue($descriptor->isConfigured());
    }

    public function testMustFilledKeyMissingFromConfiguration(): void
    {
        $descriptor = new DescriptorMissingKeyTester(['name' => 'test', 'unknown' => 'value']);

        // Key not declared in CONFIGURATION is dropped, so it can never be filled
        $this->assertNull($descriptor->get('unknown'));
        $this->assertFalse($descriptor->isConfigured());
    }
}
