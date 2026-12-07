<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper\OAuth2\Client;

use Dotclear\Helper\OAuth2\Client\GrantTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GrantTypesTest extends TestCase
{
    public function testCases(): void
    {
        $this->assertSame(
            ['AUTHORIZATION_CODE', 'CLIENT_CREDENTIALS', 'REFRESH_TOKEN', 'PASSWORD'],
            array_map(static fn (GrantTypes $case): string => $case->name, GrantTypes::cases())
        );
    }

    #[DataProvider('dataProviderValues')]
    public function testValues(GrantTypes $case, string $value): void
    {
        // Values are those defined by RFC 6749
        $this->assertSame($value, $case->value);
        $this->assertSame($case, GrantTypes::from($value));
    }

    /**
     * @return array<string, array{0: GrantTypes, 1: string}>
     */
    public static function dataProviderValues(): array
    {
        return [
            'authorization code' => [GrantTypes::AUTHORIZATION_CODE, 'authorization_code'],
            'client credentials' => [GrantTypes::CLIENT_CREDENTIALS, 'client_credentials'],
            'refresh token'      => [GrantTypes::REFRESH_TOKEN, 'refresh_token'],
            'password'           => [GrantTypes::PASSWORD, 'password'],
        ];
    }

    #[DataProvider('dataProviderInvalidValues')]
    public function testInvalidValues(string $value): void
    {
        $this->assertNull(GrantTypes::tryFrom($value));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dataProviderInvalidValues(): array
    {
        return [
            'empty'      => [''],
            'uppercase'  => ['AUTHORIZATION_CODE'],
            'implicit'   => ['implicit'],
            'with space' => [' password'],
        ];
    }
}
