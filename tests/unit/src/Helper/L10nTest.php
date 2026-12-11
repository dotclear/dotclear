<?php

declare(strict_types=1);

namespace Dotclear\Tests\Helper;

use PHPUnit\Framework\TestCase;

class L10nTest extends TestCase
{
    private string $l10n_dir;

    protected function setUp(): void
    {
        $this->l10n_dir = (string) realpath(implode(DIRECTORY_SEPARATOR, [__DIR__, '..', '..', 'fixtures', 'src', 'Helper', 'L10n']));
    }

    public function testWithEmpty(): void
    {
        $this->assertEquals(
            '',
            __('')
        );
    }

    public function testWithoutTranslation(): void
    {
        $text = <<<'TEXT'
            Ardeo, mihi credite, Patres conscripti (id quod vosmet de me existimatis et facitis ipsi) incredibili quodam amore patriae, qui me amor et subvenire olim impendentibus periculis maximis cum dimicatione capitis, et rursum, cum omnia tela undique esse intenta in patriam viderem, subire coegit atque excipere unum pro universis. Hic me meus in rem publicam animus pristinus ac perennis cum C. Caesare reducit, reconciliat, restituit in gratiam.

            Cuius acerbitati uxor grave accesserat incentivum, germanitate Augusti turgida supra modum, quam Hannibaliano regi fratris filio antehac Constantinus iunxerat pater, Megaera quaedam mortalis, inflammatrix saevientis adsidua, humani cruoris avida nihil mitius quam maritus; qui paulatim eruditiores facti processu temporis ad nocendum per clandestinos versutosque rumigerulos conpertis leviter addere quaedam male suetos falsa et placentia sibi discentes, adfectati regni vel artium nefandarum calumnias insontibus adfligebant.

            Verum ad istam omnem orationem brevis est defensio. Nam quoad aetas M. Caeli dare potuit isti suspicioni locum, fuit primum ipsius pudore, deinde etiam patris diligentia disciplinaque munita. Qui ut huic virilem togam deditšnihil dicam hoc loco de me; tantum sit, quantum vos existimatis; hoc dicam, hunc a patre continuo ad me esse deductum; nemo hunc M. Caelium in illo aetatis flore vidit nisi aut cum patre aut mecum aut in M. Crassi castissima domo, cum artibus honestissimis erudiretur.
            TEXT;

        $this->assertEquals(
            $text,
            __($text)
        );
    }

    public function testSimpleSingular(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','core']));

        $this->assertEquals(
            'Dotclear a été mis à jour.',
            __('Dotclear has been upgraded.')
        );
    }

    public function testZeroForCountEn(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertEquals(
            'plural',
            __('singular', 'plural', 0)
        );
    }

    public function testZeroForCountFr(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','main']));

        $this->assertEquals(
            'Catégories supprimées avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 0)
        );
        $this->assertEquals(
            'Temps: %1 secondes',
            __('Time: %1 second', 'Time: %1 seconds and Next', 2)
        );
    }

    public function testZeroForCountFrUsingLang(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','main']));
        \Dotclear\Helper\L10n::lang('fr');

        $this->assertEquals(
            'Catégorie supprimée avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 0)
        );
    }

    public function testPluralWithSingularOnly(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','main']));

        $this->assertEquals(
            'Dotclear a été mis à jour (pluriel).',
            __('Dotclear has been upgraded.', 'Dotclear has been upgraded (plural).', 0)
        );
    }

    public function testCodeLang(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertFalse(
            \Dotclear\Helper\L10n::isCode('xx')
        );
        $this->assertTrue(
            \Dotclear\Helper\L10n::isCode('fr')
        );
        $this->assertTrue(
            \Dotclear\Helper\L10n::isCode('ja')
        );
    }

    public function testChangeNonExistingLangShouldUseDefaultOne(): void
    {
        \Dotclear\Helper\L10n::init('en');

        $this->assertEquals(
            'en',
            \Dotclear\Helper\L10n::lang('xx')
        );
    }

    public function testGetLanguageName(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertEquals(
            'Français',
            \Dotclear\Helper\L10n::getLanguageName('fr')
        );
    }

    public function testGetCode(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertEquals(
            'fr',
            \Dotclear\Helper\L10n::getCode('Français')
        );
        $this->assertEquals(
            'es',
            \Dotclear\Helper\L10n::getCode(\Dotclear\Helper\L10n::getLanguageName('es'))
        );
        $this->assertEquals(
            'ja',
            \Dotclear\Helper\L10n::getCode(\Dotclear\Helper\L10n::getLanguageName('ja'))
        );
    }

    public function testPhpFormatSingular(): void
    {
        $text = <<<'TEXT'
            Ardeo, mihi credite, Patres conscripti (id quod vosmet de me existimatis et facitis ipsi) incredibili quodam amore patriae, qui me amor et subvenire olim impendentibus periculis maximis cum dimicatione capitis, et rursum, cum omnia tela undique esse intenta in patriam viderem, subire coegit atque excipere unum pro universis. Hic me meus in rem publicam animus pristinus ac perennis cum C. Caesare reducit, reconciliat, restituit in gratiam.

            Cuius acerbitati uxor grave accesserat incentivum, germanitate Augusti turgida supra modum, quam Hannibaliano regi fratris filio antehac Constantinus iunxerat pater, Megaera quaedam mortalis, inflammatrix saevientis adsidua, humani cruoris avida nihil mitius quam maritus; qui paulatim eruditiores facti processu temporis ad nocendum per clandestinos versutosque rumigerulos conpertis leviter addere quaedam male suetos falsa et placentia sibi discentes, adfectati regni vel artium nefandarum calumnias insontibus adfligebant.

            Verum ad istam omnem orationem brevis est defensio. Nam quoad aetas M. Caeli dare potuit isti suspicioni locum, fuit primum ipsius pudore, deinde etiam patris diligentia disciplinaque munita. Qui ut huic virilem togam deditšnihil dicam hoc loco de me; tantum sit, quantum vos existimatis; hoc dicam, hunc a patre continuo ad me esse deductum; nemo hunc M. Caelium in illo aetatis flore vidit nisi aut cum patre aut mecum aut in M. Crassi castissima domo, cum artibus honestissimis erudiretur.
            TEXT;

        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','php-format']));

        $this->assertEquals(
            sprintf('Message envoyé avec succès à %s.', $text),
            sprintf(__('The e-mail was sent successfully to %s.'), $text)
        );
    }

    public function testPluralWithoutTranslation(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'dummy']));

        $this->assertEquals(
            'The category has been successfully removed.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 1)
        );
        $this->assertEquals(
            'The categories have been successfully removed.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 2)
        );
    }

    public function testPluralWithEmptyTranslation(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'empty']));

        $this->assertEquals(
            'The category has been successfully removed.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 1)
        );
        $this->assertEquals(
            'The categories have been successfully removed.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 2)
        );
    }

    public function testPluralForLanguageWithoutPluralForms(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertEquals(
            \Dotclear\Helper\L10n::getLanguagePluralsNumber('en'),
            \Dotclear\Helper\L10n::getLanguagePluralsNumber('aa')
        );
        $this->assertEquals(
            \Dotclear\Helper\L10n::getLanguagePluralExpression('en'),
            \Dotclear\Helper\L10n::getLanguagePluralExpression('aa')
        );
    }

    public function testSimplePlural(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','main']));

        /*
        msgid "The category has been successfully removed."
        msgid_plural "The categories have been successfully removed."
        msgstr[0] "Catégorie supprimée avec succès."
        msgstr[1] "Catégories supprimées avec succès."
         */

        $this->assertEquals(
            'Catégorie supprimée avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 1)
        );
        $this->assertEquals(
            'Catégories supprimées avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 2)
        );
    }

    public function testSimplePluralNone(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'ja','core']));
        \Dotclear\Helper\L10n::lang('ja');

        /*
        msgid "The category has been successfully removed."
        msgstr "カテゴリを削除しました。"
        */

        $this->assertEquals(
            'カテゴリを削除しました。',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 1)
        );
        $this->assertEquals(
            'カテゴリを削除しました。',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 2)
        );
    }

    public function testNotExistingPhpAndPoFiles(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'dummy']));

        $this->assertEquals(
            'Dotclear has been upgraded.',
            __('Dotclear has been upgraded.')
        );
    }

    public function testNotExistingPoFile(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::set(implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','nopo']));

        $this->assertEquals(
            'Dotclear a été mis à jour.',
            __('Dotclear has been upgraded.')
        );
    }

    public function testGetFilePath(): void
    {
        \Dotclear\Helper\L10n::init();

        $this->assertEquals(
            implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr','main.po']),
            \Dotclear\Helper\L10n::getFilePath($this->l10n_dir, 'main.po', 'fr')
        );
        $this->assertFalse(
            \Dotclear\Helper\L10n::getFilePath($this->l10n_dir, 'dummy.po', 'fr')
        );
    }

    public function testLegacyAliases(): void
    {
        \Dotclear\Helper\L10n::init();
        \Dotclear\Helper\L10n::legacy();

        $this->assertIsArray($GLOBALS['__l10n']);
        $GLOBALS['__l10n']['legacy test'] = 'translated';
        $this->assertIsArray($GLOBALS['__l10n_files']);
        $GLOBALS['__l10n_files'][] = 'legacy.lang.php';

        $this->assertSame('translated', \Dotclear\Helper\L10n::$locales['legacy test']);
        $this->assertContains('legacy.lang.php', \Dotclear\Helper\L10n::$files);

        unset($GLOBALS['__l10n'], $GLOBALS['__l10n_files']);
        \Dotclear\Helper\L10n::init();
    }

    public function testLoadingTranslationFileTwice(): void
    {
        \Dotclear\Helper\L10n::init();
        $file = implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr', 'main']);

        $this->assertTrue(\Dotclear\Helper\L10n::set($file));
        $this->assertTrue(\Dotclear\Helper\L10n::set($file));
        $this->assertCount(1, \Dotclear\Helper\L10n::$files);
    }

    public function testParsePoFileHeaderAndPluralContinuations(): void
    {
        $content = <<<'PO'
            msgid ""
            msgstr ""
            "Project-Id-Version: Test\n"
            " continuation\n"
            "Unknown: \n"
            "malformed header\n"

            msgid "item"
            msgstr "singular"
            msgstr[0] "zero"
            msgstr[1] "one"
            " continued"

            msgid "item plural"
            msgid_plural "items"
            " plural"
            msgstr[0] "item"
            " continued"
            msgstr[1] "items"
            PO;
        $file = $this->tempPoFile($content);
        $this->assertIsString($file);

        try {
            $parsed = \Dotclear\Helper\L10n::parsePoFile($file);

            $this->assertIsArray($parsed);
            $this->assertSame('Test continuation', $parsed[0]['Project-Id-Version']);
            $this->assertSame(['singular', 'zero', 'one continued'], $parsed[1][0]['msgstr']);
            $this->assertSame('items plural', $parsed[1][1]['msgid_plural'] ?? null);
            $this->assertSame(['item continued', 'items'], $parsed[1][1]['msgstr']);
        } finally {
            unlink($file);
        }
    }

    public function testGetPoFileWithoutEntries(): void
    {
        $file = $this->tempPoFile("# no translations\n");
        $this->assertIsString($file);

        try {
            $this->assertSame([], \Dotclear\Helper\L10n::getPoFile($file));
        } finally {
            unlink($file);
        }
    }

    public function testMultiLineIdString(): void
    {
        \Dotclear\Helper\L10n::init();

        $en_str  = 'Not a real long sentence';
        $content = 'msgid ""' . "\n" . '"';
        $content .= implode('"' . "\n" . '" ', explode(' ', $en_str));
        $content .= '"' . "\n";
        $content .= 'msgstr "Pas vraiment une très longue phrase"' . "\n";

        $tmp_file = $this->tempPoFile($content);
        \Dotclear\Helper\L10n::set(str_replace('.po', '', (string) $tmp_file));

        $this->assertEquals(
            'Pas vraiment une très longue phrase',
            __($en_str)
        );

        if (file_exists((string) $tmp_file)) {
            unlink((string) $tmp_file);
        }
    }

    public function testMultiLineValueString(): void
    {
        \Dotclear\Helper\L10n::init();

        $en_str  = 'Not a real long sentence';
        $fr_str  = 'Pas vraiment une très longue phrase';
        $content = 'msgid "' . $en_str . '"' . "\n";
        $content .= 'msgstr ""' . "\n" . '"';
        $content .= implode('"' . "\n" . '" ', explode(' ', $fr_str));
        $content .= '"' . "\n";

        $tmp_file = $this->tempPoFile($content);
        \Dotclear\Helper\L10n::set(str_replace('.po', '', (string) $tmp_file));

        $this->assertEquals(
            $fr_str,
            __($en_str)
        );

        if (file_exists((string) $tmp_file)) {
            unlink((string) $tmp_file);
        }
    }

    public function testEscapedStrings(): void
    {
        $content = 'msgid "Say \"hi\"\nnow"' . "\n" . 'msgstr "Dire \"salut\"\nmaintenant"' . "\n\n";
        $content .= 'msgid "Back\\\\slash and \\\\n"' . "\n" . 'msgstr "Antislash et \\\\n"' . "\n\n";
        $content .= 'msgid "Tab\there"' . "\n" . 'msgstr "Tabulation\tici"' . "\n\n";
        $content .= 'msgid "Windows\r\nline"' . "\n" . 'msgstr "Ligne\r\nWindows"' . "\n";

        $tmp_file = $this->tempPoFile($content);
        $strings  = \Dotclear\Helper\L10n::getPoFile((string) $tmp_file);

        $this->assertSame([
            "Say \"hi\"\nnow"     => "Dire \"salut\"\nmaintenant",
            'Back\\slash and \\n' => 'Antislash et \\n',
            "Tab\there"           => "Tabulation\tici",
            "Windows\r\nline"     => "Ligne\r\nWindows",
        ], $strings);

        if (file_exists((string) $tmp_file)) {
            unlink((string) $tmp_file);
        }
    }

    public function testSimpleStringInPhpFile(): void
    {
        \Dotclear\Helper\L10n::init();

        $file = implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr', 'simple']);
        if (file_exists("$file.lang.php")) {
            unlink("$file.lang.php");
        }
        \Dotclear\Helper\L10n::generatePhpFileFromPo($file);
        \Dotclear\Helper\L10n::set($file);

        $this->assertEquals(
            ['Dotclear has been upgraded.' => 'Dotclear a été mis à jour.'],
            ['Dotclear has been upgraded.' => __('Dotclear has been upgraded.')]
        );
    }

    public function testPluralStringsInPhpFile(): void
    {
        \Dotclear\Helper\L10n::init();

        $file = implode(DIRECTORY_SEPARATOR, [$this->l10n_dir, 'fr', 'plurals']);
        if (file_exists("$file.lang.php")) {
            unlink("$file.lang.php");
        }
        \Dotclear\Helper\L10n::generatePhpFileFromPo($file);
        \Dotclear\Helper\L10n::set($file);

        $this->assertEquals(
            'Catégorie supprimée avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 1)
        );
        $this->assertEquals(
            'Catégories supprimées avec succès.',
            __('The category has been successfully removed.', 'The categories have been successfully removed.', 12)
        );
    }

    public function testParsePluralExpression(): void
    {
        $this->assertCount(
            2,
            \Dotclear\Helper\L10n::parsePluralExpression('nplurals=2; plural=(n > 1)')
        );
        $this->assertContains(
            '(n > 1)',
            \Dotclear\Helper\L10n::parsePluralExpression('nplurals=2; plural=(n > 1)')
        );
        $this->assertCount(
            2,
            \Dotclear\Helper\L10n::parsePluralExpression('nplurals=6; plural=(n == 0 ? 0 : n == 1 ? 1 : n == 2 ? 2 : n % 100 >= 3 && n % 100 <= 10 ? 3 : n % 100 >= 11 ? 4 : 5)')
        );
        $this->assertContains(
            '(n == 0  ? ( 0 ) : ( n == 1  ? ( 1 ) : ( n == 2  ? ( 2 ) : ( n % 100 >= 3 && n % 100 <= 10  ? ( 3 ) : ( n % 100 >= 11  ? ( 4 ) : ( 5))))))',
            \Dotclear\Helper\L10n::parsePluralExpression('nplurals=6; plural=(n == 0 ? 0 : n == 1 ? 1 : n == 2 ? 2 : n % 100 >= 3 && n % 100 <= 10 ? 3 : n % 100 >= 11 ? 4 : 5)')
        );
    }

    public function testGetISOcodes(): void
    {
        $this->assertContains(
            'Français',
            \Dotclear\Helper\L10n::getISOcodes()
        );
        $this->assertContains(
            'fr',
            \Dotclear\Helper\L10n::getISOcodes(true)
        );
        $this->assertContains(
            'fr - Français',
            \Dotclear\Helper\L10n::getISOcodes(false, true)
        );
        $this->assertContains(
            'fr',
            \Dotclear\Helper\L10n::getISOcodes(true, true)
        );
    }

    public function testGetTextDirection(): void
    {
        $this->assertEquals(
            'ltr',
            \Dotclear\Helper\L10n::getLanguageTextDirection('fr')
        );
        $this->assertEquals(
            'rtl',
            \Dotclear\Helper\L10n::getLanguageTextDirection('ar')
        );
    }

    public function testGetLanguagesDefinitions(): void
    {
        $this->assertNotEmpty(
            $this->getLanguagesDefinitions(0)
        );
        $this->assertEmpty(
            $this->getLanguagesDefinitions(13)
        );
        $this->assertContains(
            'fr',
            $this->getLanguagesDefinitions(0)
        );
        $this->assertContains(
            'fre',
            $this->getLanguagesDefinitions(1)
        );
        $this->assertContains(
            'French',
            $this->getLanguagesDefinitions(2)
        );
        $this->assertContains(
            'Français',
            $this->getLanguagesDefinitions(3)
        );
        $this->assertContains(
            'ltr',
            $this->getLanguagesDefinitions(4)
        );
        $this->assertContains(
            2,
            $this->getLanguagesDefinitions(5)
        );
        $this->assertContains(
            'n > 1',
            $this->getLanguagesDefinitions(6)
        );
    }

    /**
     * Call protected L10n::getLanguagesDefinitions()
     *
     * @return array<mixed>
     */
    protected function getLanguagesDefinitions(int $type): array
    {
        $definitions = (new \ReflectionMethod(\Dotclear\Helper\L10n::class, 'getLanguagesDefinitions'))->invokeArgs(null, [$type]);
        $this->assertIsArray($definitions);

        return $definitions;
    }

    protected function tempPoFile(string $content): string|false
    {
        $output = realpath(sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'dc-temp-test-' . bin2hex(random_bytes(8)) . '.po';

        file_put_contents($output, $content);

        return $output;
    }
}
