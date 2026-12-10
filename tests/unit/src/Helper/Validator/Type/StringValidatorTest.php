<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use Dotclear\Helper\Validator\Exception\SchemaException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers StringValidator
 */
final class StringValidatorTest extends TestCase
{
    private StringValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new StringValidator();
    }

    public function testValidateString(): void
    {
        $this->assertSame('hello', $this->validator->validate('hello'));
        $this->assertSame('', $this->validator->validate(''));
        $this->assertSame('test', $this->validator->validate('test'));
    }

    public function testValidateInteger(): void
    {
        $this->assertSame('42', $this->validator->validate(42));
        $this->assertSame('0', $this->validator->validate(0));
    }

    public function testValidateFloat(): void
    {
        $this->assertSame('3.14', $this->validator->validate(3.14));
    }

    public function testValidateBoolean(): void
    {
        $this->assertSame('1', $this->validator->validate(true));
        $this->assertSame('', $this->validator->validate(false));
    }

    public function testValidateWithDefault(): void
    {
        $result = $this->validator->validate(null, 'default');
        $this->assertSame('default', $result);

        $result = $this->validator->validate('', 'default');
        $this->assertSame('', $result);
    }

    public function testValidateNull(): void
    {
        $result = $this->validator->validate(null);
        $this->assertNull($result);
    }

    public function testInvalidType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate([]);
    }

    public function testInvalidObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate(new \stdClass());
    }

    public function testRuleMinLength(): void
    {
        $result = $this->validator->validate('hello', null, ['min_length' => 3]);
        $this->assertSame('hello', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('hi', null, ['min_length' => 3]);
    }

    public function testRuleMaxLength(): void
    {
        $result = $this->validator->validate('hi', null, ['max_length' => 5]);
        $this->assertSame('hi', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('hello', null, ['max_length' => 3]);
    }

    public function testRuleLengthRange(): void
    {
        $result = $this->validator->validate('hello', null, ['length' => [3, 10]]);
        $this->assertSame('hello', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('hi', null, ['length' => [3, 10]]);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('hello world', null, ['length' => [3, 10]]);
    }

    public function testRuleRegex(): void
    {
        $result = $this->validator->validate('abc123', null, ['regex' => '/^[a-z]+[0-9]+$/']);
        $this->assertSame('abc123', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('123abc', null, ['regex' => '/^[a-z]+[0-9]+$/']);
    }

    public function testRuleNotEmpty(): void
    {
        $result = $this->validator->validate('hello', null, ['not_empty' => true]);
        $this->assertSame('hello', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('   ', null, ['not_empty' => true]);
    }

    public function testRuleEmail(): void
    {
        $result = $this->validator->validate('test@example.com', null, ['email' => true]);
        $this->assertSame('test@example.com', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('invalid-email', null, ['email' => true]);
    }

    public function testRuleUrl(): void
    {
        $result = $this->validator->validate('https://example.com', null, ['url' => true]);
        $this->assertSame('https://example.com', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('not-a-url', null, ['url' => true]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dataProviderUrlWithForbiddenScheme(): array
    {
        return [
            'javascript' => ['javascript://comment%0Aalert(1)'],
            'data'       => ['data://text/plain;base64,SGVsbG8='],
            'ftp'        => ['ftp://example.com/file'],
            'file'       => ['file://localhost/etc/passwd'],
        ];
    }

    #[DataProvider('dataProviderUrlWithForbiddenScheme')]
    public function testRuleUrlRejectsSchemesOtherThanHttp(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('URL scheme must be one of: http, https');
        $this->validator->validate($url, null, ['url' => true]);
    }

    public function testRuleUrlWithCustomSchemes(): void
    {
        $this->assertSame('ftp://example.com/file', $this->validator->validate('ftp://example.com/file', null, ['url' => ['ftp', 'sftp']]));
        $this->assertSame('HTTP://EXAMPLE.COM', $this->validator->validate('HTTP://EXAMPLE.COM', null, ['url' => true]));

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('https://example.com', null, ['url' => ['ftp']]);
    }

    public function testRuleUrlWithInvalidRuleValue(): void
    {
        $this->expectException(SchemaException::class);
        $this->validator->validate('https://example.com', null, ['url' => []]);
    }

    public function testRuleIpV4(): void
    {
        $result = $this->validator->validate('192.168.1.1', null, ['ip' => 'v4']);
        $this->assertSame('192.168.1.1', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('2001:0db8:85a3:0000:0000:8a2e:0370:7334', null, ['ip' => 'v4']);
    }

    public function testRuleIpV6(): void
    {
        $result = $this->validator->validate('2001:0db8:85a3:0000:0000:8a2e:0370:7334', null, ['ip' => 'v6']);
        $this->assertSame('2001:0db8:85a3:0000:0000:8a2e:0370:7334', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('192.168.1.1', null, ['ip' => 'v6']);
    }

    public function testRuleIpAny(): void
    {
        $result = $this->validator->validate('192.168.1.1', null, ['ip' => true]);
        $this->assertSame('192.168.1.1', $result);

        $result = $this->validator->validate('2001:0db8:85a3:0000:0000:8a2e:0370:7334', null, ['ip' => true]);
        $this->assertSame('2001:0db8:85a3:0000:0000:8a2e:0370:7334', $result);
    }

    public function testRuleIn(): void
    {
        $result = $this->validator->validate('a', null, ['in' => ['a', 'b', 'c']]);
        $this->assertSame('a', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('d', null, ['in' => ['a', 'b', 'c']]);
    }

    public function testRuleNotIn(): void
    {
        $result = $this->validator->validate('d', null, ['not_in' => ['a', 'b', 'c']]);
        $this->assertSame('d', $result);

        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate('a', null, ['not_in' => ['a', 'b', 'c']]);
    }

    public function testWithTrimFilter(): void
    {
        $result = $this->validator->validate('  hello  ', null, [], ['trim']);
        $this->assertSame('hello', $result);
    }

    public function testWithUppercaseFilter(): void
    {
        $result = $this->validator->validate('hello', null, [], ['strtoupper']);
        $this->assertSame('HELLO', $result);
    }

    public function testWithMultipleFilters(): void
    {
        $result = $this->validator->validate('  Hello  ', null, [], ['trim', 'strtolower']);
        $this->assertSame('hello', $result);
    }

    public function testFilterRuleRunsBeforeValidationRulesAndReturnsFilteredValue(): void
    {
        $result = $this->validator->validate(
            '  HELLO  ',
            null,
            [
                'filter'     => ['trim', 'strtolower'],
                'in'         => ['hello'],
                'not_empty'  => true,
                'max_length' => 5,
            ]
        );

        $this->assertSame('hello', $result);
    }

    public function testFilterRuleRejectsNonStringResult(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected string value');
        $this->validator->validate('hello', null, [
            'filter' => [static fn (mixed $value): int => is_string($value) ? 1 : 0],
        ]);
    }

    public function testEmptyStringWithNotEmptyRule(): void
    {
        $result = $this->validator->validate('', null, ['not_empty' => false]);
        $this->assertSame('', $result);
    }

    public function testEmptyStringIsRejectedByNotEmptyRule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('String cannot be empty');
        $this->validator->validate('', null, ['not_empty' => true]);
    }

    public function testFilterCanChangeTypeToCompatibleString(): void
    {
        $result = $this->validator->validate(123, null, [], [
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
        ]);
        $this->assertSame('123', $result);
    }

    public function testFilterChangingStringToOtherTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected string value');
        $this->validator->validate('hello', null, [], [
            static fn (mixed $value): int => is_scalar($value) ? strlen((string) $value) : 0,
        ]);
    }
}
