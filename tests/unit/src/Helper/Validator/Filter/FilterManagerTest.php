<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Filter;

use Dotclear\Helper\Validator\Exception\SchemaException;
use PHPUnit\Framework\TestCase;

/**
 * @covers FilterManager
 */
final class FilterManagerTest extends TestCase
{
    public function testApplySingleFilter(): void
    {
        $result = FilterManager::apply('  hello  ', 'trim');
        $this->assertSame('hello', $result);
    }

    public function testApplyMultipleFilters(): void
    {
        $result = FilterManager::apply('  HELLO  ', ['trim', 'strtolower']);
        $this->assertSame('hello', $result);
    }

    public function testApplyFilterToNonString(): void
    {
        $result = FilterManager::apply(123, 'trim');
        $this->assertSame(123, $result);
    }

    public function testTrimFilter(): void
    {
        $this->assertSame('test', FilterManager::apply(' test ', 'trim'));
        $this->assertSame('test', FilterManager::apply("\ttest\t", 'trim'));
        $this->assertSame('test', FilterManager::apply("\ntest\n", 'trim'));
    }

    public function testStripTagsFilter(): void
    {
        $this->assertSame('hello', FilterManager::apply('<p>hello</p>', 'strip_tags'));
        $this->assertSame('hello world', FilterManager::apply('<b>hello</b> <i>world</i>', 'strip_tags'));
    }

    public function testHtmlspecialcharsFilter(): void
    {
        $result = FilterManager::apply('<script>', 'htmlspecialchars');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testHtmlCleanFilter(): void
    {
        $result = FilterManager::apply('<p>test</p>', 'html_clean');
        $this->assertSame('test', $result);
    }

    public function testStrtolowerFilter(): void
    {
        $this->assertSame('hello', FilterManager::apply('HELLO', 'strtolower'));
    }

    public function testStrtoupperFilter(): void
    {
        $this->assertSame('HELLO', FilterManager::apply('hello', 'strtoupper'));
    }

    public function testAddslashesFilterIsNotAvailable(): void
    {
        // addslashes protects against no injection, it is deliberately not provided
        $this->assertFalse(FilterManager::hasFilter('addslashes'));

        $this->expectException(SchemaException::class);
        FilterManager::apply("test'quote", 'addslashes');
    }

    public function testMbStrtolowerFilter(): void
    {
        $this->assertSame('hello', FilterManager::apply('HELLO', 'mb_strtolower'));
    }

    public function testRawurlencodeFilter(): void
    {
        $result = FilterManager::apply('test value', 'rawurlencode');
        $this->assertSame('test%20value', $result);
    }

    public function testUrlencodeFilter(): void
    {
        $result = FilterManager::apply('test value', 'urlencode');
        $this->assertSame('test+value', $result);
    }

    public function testInvalidFilter(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Unknown filter "nonexistent_filter"');
        FilterManager::apply('test', 'nonexistent_filter');
    }

    public function testAddCustomFilter(): void
    {
        FilterManager::addFilter('custom', fn ($v) => strtoupper((string) $v));

        $result = FilterManager::apply('hello', 'custom');
        $this->assertSame('HELLO', $result);

        // Clean up
        FilterManager::removeFilter('custom');
    }

    public function testRemoveFilter(): void
    {
        FilterManager::addFilter('temp_filter', fn ($v) => $v);
        $this->assertTrue(FilterManager::hasFilter('temp_filter'));

        FilterManager::removeFilter('temp_filter');
        $this->assertFalse(FilterManager::hasFilter('temp_filter'));
    }

    public function testExistingFilterCannotBeReplaced(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Filter "trim" already exists and cannot be replaced');
        FilterManager::addFilter('trim', fn ($v) => $v);
    }

    public function testCustomFilterCannotBeReplaced(): void
    {
        FilterManager::addFilter('custom_once', fn ($v) => $v);

        try {
            FilterManager::addFilter('custom_once', fn ($v) => 'other');
            $this->fail('Expected custom filter replacement to be rejected');
        } catch (SchemaException) {
            $this->assertSame('value', FilterManager::apply('value', 'custom_once'));
        } finally {
            FilterManager::removeFilter('custom_once');
        }
    }

    public function testBuiltinFilterCannotBeRemoved(): void
    {
        foreach (FilterManager::BUILTIN_FILTERS as $name) {
            try {
                FilterManager::removeFilter($name);
                $this->fail(sprintf('Expected built-in filter "%s" removal to be rejected', $name));
            } catch (SchemaException) {
                $this->assertTrue(FilterManager::hasFilter($name));
            }
        }
    }

    public function testHasFilter(): void
    {
        $this->assertTrue(FilterManager::hasFilter('trim'));
        $this->assertTrue(FilterManager::hasFilter('strip_tags'));
        $this->assertFalse(FilterManager::hasFilter('nonexistent'));
    }

    public function testGetFilters(): void
    {
        $filters = FilterManager::getFilters();

        $this->assertIsArray($filters);
        $this->assertContains('trim', $filters);
        $this->assertContains('strip_tags', $filters);
        $this->assertContains('htmlspecialchars', $filters);
    }

    public function testApplyCallableFilter(): void
    {
        $result = FilterManager::apply('test', [fn ($v) => strtoupper($v)]);
        $this->assertSame('TEST', $result);
    }

    public function testApplyMultipleFiltersWithCallable(): void
    {
        $result = FilterManager::apply('test', ['trim', fn ($v) => strtoupper($v)]);
        $this->assertSame('TEST', $result);
    }
}
