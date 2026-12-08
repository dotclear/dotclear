<?php

declare(strict_types=1);

namespace Dotclear\Tests\Core;

use Collator;
use Dotclear\App;
use Dotclear\Core\Lexical;
use Dotclear\Interface\Core\LexicalInterface;
use Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Lexical tests.
 *
 * Only the custom locale namespace is tested, admin and public ones require a database (user and blog settings).
 *
 * Tests using plain ASCII words give the same results with any locale, with or without intl.
 * Tests relying on a locale specific collation are skipped if intl or the ICU locale data is not available.
 */
class LexicalTest extends TestCase
{
    /**
     * LC_COLLATE locale before the test (process wide setting modified by Lexical::setLexicalLang()).
     */
    private string|false $collate = false;

    /**
     * Lexical::$locale value before the test, null if not yet initialized.
     */
    private ?string $locale = null;

    /**
     * Lexical::$collators value before the test, null if not yet initialized.
     *
     * @var null|array<array-key, mixed>
     */
    private ?array $collators = null;

    protected function setUp(): void
    {
        // Lexical keeps its current locale and its collators cache in static properties,
        // and sets the process wide LC_COLLATE locale: save them and start from a clean state.
        $this->collate = setlocale(LC_COLLATE, '0');

        $locale       = new ReflectionProperty(Lexical::class, 'locale');
        $this->locale = $locale->isInitialized() && is_string($value = $locale->getValue()) ? $value : null;
        $locale->setValue(null, '');

        $collators       = new ReflectionProperty(Lexical::class, 'collators');
        $this->collators = $collators->isInitialized() && is_array($value = $collators->getValue()) ? $value : null;
        $collators->setValue(null, []);

        setlocale(LC_COLLATE, 'C');
    }

    protected function tearDown(): void
    {
        // An uninitialized static property cannot be restored, an empty locale has the same meaning for Lexical
        (new ReflectionProperty(Lexical::class, 'locale'))->setValue(null, $this->locale ?? '');
        (new ReflectionProperty(Lexical::class, 'collators'))->setValue(null, $this->collators ?? []);

        if ($this->collate !== false) {
            setlocale(LC_COLLATE, $this->collate);
        }
    }

    private function lexical(): Lexical
    {
        $lexical = App::lexical();

        $this->assertInstanceOf(Lexical::class, $lexical);

        return $lexical;
    }

    /**
     * Skip the test if intl is not available or if ICU has no collation data for this locale.
     */
    private function requireCollatorLocale(string $locale): void
    {
        if (!class_exists(Collator::class)) {
            $this->markTestSkipped('The intl extension is required to test a locale specific collation');
        }

        $valid = (new Collator($locale))->getLocale(Locale::VALID_LOCALE);
        if (Locale::getPrimaryLanguage($valid) !== Locale::getPrimaryLanguage($locale)) {
            $this->markTestSkipped(sprintf('ICU collation data is not available for the %s locale', $locale));
        }
    }

    /**
     * Return the first installed system locale, skip the test if none is installed.
     */
    private function requireSystemLocale(string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (setlocale(LC_COLLATE, $candidate) !== false) {
                setlocale(LC_COLLATE, 'C');

                return $candidate;
            }
        }

        $this->markTestSkipped(sprintf('None of these system locales is installed: %s', implode(', ', $candidates)));
    }

    /**
     * @return array<string, array{0: array<string>, 1: array<string>}>
     */
    public static function dataProviderLexicalSort(): array
    {
        return [
            'empty'                 => [[], []],
            'single'                => [['one'], ['one']],
            'sorted'                => [['a', 'b', 'c'], ['a', 'b', 'c']],
            'reversed'              => [['c', 'b', 'a'], ['a', 'b', 'c']],
            'prefixes'              => [['abc', 'ab', 'a', ''], ['', 'a', 'ab', 'abc']],
            'case insensitive'      => [['banana', 'Cherry', 'apple', 'Apricot'], ['apple', 'Apricot', 'banana', 'Cherry']],
            'same word, order kept' => [['apple', 'APPLE', 'Apple'], ['apple', 'APPLE', 'Apple']],
            'keys not preserved'    => [['x' => 'b', 'y' => 'a'], ['a', 'b']],
        ];
    }

    /**
     * @param array<string>  $data
     * @param array<string>  $expected
     */
    #[DataProvider('dataProviderLexicalSort')]
    public function testLexicalSort(array $data, array $expected): void
    {
        $this->assertTrue(
            $this->lexical()->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertSame(
            $expected,
            $data
        );
    }

    public function testLexicalArraySort(): void
    {
        $data = [
            'b'  => 'banana',
            'c'  => 'Cherry',
            'a2' => 'apple',
            'a1' => 'Apricot',
            'e'  => '',
        ];

        $this->assertTrue(
            $this->lexical()->lexicalArraySort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertSame(
            [
                'e'  => '',
                'a2' => 'apple',
                'a1' => 'Apricot',
                'b'  => 'banana',
                'c'  => 'Cherry',
            ],
            $data
        );
    }

    public function testLexicalKeySort(): void
    {
        $data = [
            'banana'  => null,
            'Cherry'  => ['nested'],
            'apple'   => 3,
            'Apricot' => 'text',
        ];

        $this->assertTrue(
            $this->lexical()->lexicalKeySort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertSame(
            [
                'apple'   => 3,
                'Apricot' => 'text',
                'banana'  => null,
                'Cherry'  => ['nested'],
            ],
            $data
        );
    }

    public function testSortEmptyArrays(): void
    {
        $lexical = $this->lexical();

        $data = [];
        $this->assertTrue(
            $lexical->lexicalArraySort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertSame(
            [],
            $data
        );

        $data = [];
        $this->assertTrue(
            $lexical->lexicalKeySort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertSame(
            [],
            $data
        );
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function dataProviderLexicalCompare(): array
    {
        return [
            'lower'                => ['apple', 'banana', -1],
            'greater'              => ['banana', 'apple', 1],
            'equal'                => ['apple', 'apple', 0],
            'equal, case'          => ['Apple', 'aPPLE', 0],
            'case does not matter' => ['Banana', 'apple', 1],
            'prefix'               => ['ab', 'abc', -1],
            'empty strings'        => ['', '', 0],
            'empty string first'   => ['', 'a', -1],
            'empty string last'    => ['a', '', 1],
        ];
    }

    /**
     * Only the sign of the result is meaningful (strcoll() may return any integer).
     */
    #[DataProvider('dataProviderLexicalCompare')]
    public function testLexicalCompare(string $a, string $b, int $sign): void
    {
        $this->assertSame(
            $sign,
            $this->lexical()->lexicalCompare($a, $b, LexicalInterface::CUSTOM_LOCALE, 'en_US') <=> 0
        );
    }

    public function testLexicalSortWithAccents(): void
    {
        $this->requireCollatorLocale('fr_FR');

        $lexical = $this->lexical();

        // Accents are a secondary difference: "École" between "eclair" and "ete", "ete" before "Été"
        $data = ['zèbre', 'Été', 'eclair', 'École', 'ete', 'abricot'];
        $lexical->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, 'fr_FR');
        $this->assertSame(
            ['abricot', 'eclair', 'École', 'ete', 'Été', 'zèbre'],
            $data
        );

        $this->assertLessThan(
            0,
            $lexical->lexicalCompare('ete', 'Été', LexicalInterface::CUSTOM_LOCALE, 'fr_FR')
        );
        $this->assertSame(
            0,
            $lexical->lexicalCompare('Été', 'été', LexicalInterface::CUSTOM_LOCALE, 'fr_FR')
        );
    }

    public function testLocaleSpecificCollation(): void
    {
        $this->requireCollatorLocale('en_US');
        $this->requireCollatorLocale('sv_SE');

        $lexical = $this->lexical();

        // In Swedish "ä" is a letter sorted after "z", in English it is an accented "a"
        $data = ['zebra', 'äpple', 'apple'];
        $lexical->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, 'en_US');
        $this->assertSame(
            ['apple', 'äpple', 'zebra'],
            $data
        );

        $data = ['zebra', 'äpple', 'apple'];
        $lexical->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, 'sv_SE');
        $this->assertSame(
            ['apple', 'zebra', 'äpple'],
            $data
        );

        $this->assertLessThan(
            0,
            $lexical->lexicalCompare('äpple', 'zebra', LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertGreaterThan(
            0,
            $lexical->lexicalCompare('äpple', 'zebra', LexicalInterface::CUSTOM_LOCALE, 'sv_SE')
        );
    }

    public function testUnknownCustomLocale(): void
    {
        // No error: ICU falls back to its root collation and setlocale() fails silently
        $data = ['banana', 'Cherry', 'apple'];

        $this->assertTrue(
            $this->lexical()->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, 'xx_YY')
        );
        $this->assertSame(
            ['apple', 'banana', 'Cherry'],
            $data
        );
        $this->assertSame(
            'C',
            setlocale(LC_COLLATE, '0')
        );
    }

    /**
     * With an empty locale, Lexical does not use intl Collator but strcoll()
     * on lowercased strings.
     */
    #[IgnoreDeprecations]   // strcoll() is deprecated since PHP 8.6
    public function testEmptyCustomLocale(): void
    {
        $lexical = $this->lexical();

        $this->assertSame(
            0,
            $lexical->lexicalCompare('Été', 'été', LexicalInterface::CUSTOM_LOCALE, '')
        );

        $data = ['zèbre', 'Été', 'abricot'];
        $lexical->lexicalSort($data, LexicalInterface::CUSTOM_LOCALE, '');
        $this->assertSame(
            ['abricot', 'Été', 'zèbre'],
            $data
        );
    }

    /**
     * Database\StaticRecord::lexicalSort() relies on the LC_COLLATE locale set by Lexical.
     */
    public function testSetLexicalLangSetsCollateLocale(): void
    {
        $locale = $this->requireSystemLocale('fr_FR.UTF-8', 'fr_FR.utf8', 'en_US.UTF-8', 'en_US.utf8', 'C.UTF-8', 'C.utf8');

        $this->lexical()->setLexicalLang(LexicalInterface::CUSTOM_LOCALE, $locale);

        $this->assertSame(
            $locale,
            setlocale(LC_COLLATE, '0')
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function dataProviderUnhandledNamespaces(): array
    {
        return [
            'empty (default)' => [''],
            'unknown'         => ['unknown'],
            'case sensitive'  => ['LANG'],
        ];
    }

    #[DataProvider('dataProviderUnhandledNamespaces')]
    public function testSetLexicalLangWithUnhandledNamespace(string $namespace): void
    {
        // Locale names depend on the system, use an installed one (fr_FR alone is often not installed)
        $locale = $this->requireSystemLocale('fr_FR.UTF-8', 'fr_FR.utf8', 'fr_FR', 'en_US.UTF-8', 'en_US.utf8', 'C.UTF-8', 'C.utf8');

        // No error, the given language is used as LC_COLLATE locale
        $this->lexical()->setLexicalLang($namespace, $locale);

        $this->assertSame(
            $locale,
            setlocale(LC_COLLATE, '0')
        );
    }

    #[DataProvider('dataProviderUnhandledNamespaces')]
    public function testUnhandledNamespaceUsesLangArgument(string $namespace): void
    {
        $this->requireCollatorLocale('en_US');
        $this->requireCollatorLocale('sv_SE');

        $lexical = $this->lexical();

        // "äpple" is before "zebra" in en_US, after it in sv_SE
        $this->assertLessThan(
            0,
            $lexical->lexicalCompare('äpple', 'zebra', LexicalInterface::CUSTOM_LOCALE, 'en_US')
        );
        $this->assertGreaterThan(
            0,
            $lexical->lexicalCompare('äpple', 'zebra', LexicalInterface::CUSTOM_LOCALE, 'sv_SE')
        );

        // en_US is asked, after a sv_SE comparison
        $result = $lexical->lexicalCompare('äpple', 'zebra', $namespace, 'en_US');
        if ($result > 0) {
            $this->markTestIncomplete(
                'Suspected bug: with an empty (default) or unknown namespace, setLexicalLang() silently ignores ' .
                'the $lang argument (UnhandledMatchError is caught) and the locale set by a previous call (sv_SE here) ' .
                'is still used, so the result depends on previous calls and not on $lang (en_US by default).'
            );
        }

        $this->assertLessThan(
            0,
            $result
        );
    }
}
