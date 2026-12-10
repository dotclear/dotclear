<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use Dotclear\Helper\Validator\Exception\SchemaException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RuleCheckerTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function dataProviderValidValues(): array
    {
        return [
            'flag'        => [RuleChecker::FLAG, false],
            'int'         => [RuleChecker::INT, -5],
            'uint'        => [RuleChecker::UINT, 0],
            'number int'  => [RuleChecker::NUMBER, 3],
            'number'      => [RuleChecker::NUMBER, 2.5],
            'int pair'    => [RuleChecker::INT_PAIR, [1, 10]],
            'number pair' => [RuleChecker::NUMBER_PAIR, [0.5, 1]],
            'list'        => [RuleChecker::LIST, ['a', 'b']],
            'filters'     => [RuleChecker::FILTERS, 'trim'],
            'regex'       => [RuleChecker::REGEX, '/^[a-z]+$/'],
            'ip'          => [RuleChecker::IP, 'v6'],
            'url bool'    => [RuleChecker::URL, true],
            'url schemes' => [RuleChecker::URL, ['https']],
        ];
    }

    #[DataProvider('dataProviderValidValues')]
    public function testValidValues(string $kind, mixed $value): void
    {
        RuleChecker::check(['rule' => $value], ['rule' => $kind], 'test');

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function dataProviderInvalidValues(): array
    {
        return [
            'flag as int'       => [RuleChecker::FLAG, 1],
            'int as string'     => [RuleChecker::INT, '10'],
            'negative uint'     => [RuleChecker::UINT, -1],
            'number as string'  => [RuleChecker::NUMBER, '1.5'],
            'pair too short'    => [RuleChecker::INT_PAIR, [1]],
            'pair reversed'     => [RuleChecker::INT_PAIR, [10, 1]],
            'pair with string'  => [RuleChecker::NUMBER_PAIR, [0, '1']],
            'list as string'    => [RuleChecker::LIST, 'a'],
            'filters as int'    => [RuleChecker::FILTERS, 1],
            'invalid regex'     => [RuleChecker::REGEX, '/(/'],
            'unknown ip'        => [RuleChecker::IP, 'v5'],
            'empty url schemes' => [RuleChecker::URL, []],
            'url empty scheme'  => [RuleChecker::URL, ['']],
        ];
    }

    #[DataProvider('dataProviderInvalidValues')]
    public function testInvalidValues(string $kind, mixed $value): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Invalid value for rule "rule" of type "test"');
        RuleChecker::check(['rule' => $value], ['rule' => $kind], 'test');
    }

    public function testUnknownRule(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Unknown rule "mx" for type "test" (known rules: min, max)');
        RuleChecker::check(['mx' => 1], ['min' => RuleChecker::INT, 'max' => RuleChecker::INT], 'test');
    }
}
