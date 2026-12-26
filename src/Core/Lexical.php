<?php

/**
 * @package Dotclear
 * @subpackage Core
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */

declare(strict_types=1);

namespace Dotclear\Core;

use Dotclear\Interface\Core\LexicalInterface;
use UnhandledMatchError;

/**
 * @brief   Lexical helper.
 *
 * @since 2.28 lexical features have been grouped in this class
 * @since 2.36 constructor arguments has been replaced by Core instance
 * @since 2.41 use intl if enabled for sorting callback helper
 *
 * @todo use Collator::sort(), Collator::asort() and Collator::sortWithSortKeys() instead of usort(), uasort() and uksort() (lowercase ?)
 */
class Lexical implements LexicalInterface
{
    /**
     * Current locale set for comparison (sorting methods)
     */
    private static string $locale;

    /**
     * @var array<array-key, \Collator> $collators
     */
    private static array $collators;

    /**
     * Constructs a new instance.
     *
     * @param   Core    $core   The core container
     */
    public function __construct(
        protected Core $core
    ) {
    }

    public function lexicalSort(array &$arr, string $namespace = '', string $lang = 'en_US'): bool
    {
        $this->setLexicalLang($namespace, $lang);

        return usort($arr, $this->lexicalSortHelper(...));
    }

    public function lexicalArraySort(array &$arr, string $namespace = '', string $lang = 'en_US'): bool
    {
        $this->setLexicalLang($namespace, $lang);

        return uasort($arr, $this->lexicalSortHelper(...));
    }

    public function lexicalKeySort(array &$arr, string $namespace = '', string $lang = 'en_US'): bool
    {
        $this->setLexicalLang($namespace, $lang);

        return uksort($arr, $this->lexicalSortHelper(...));
    }

    public function setLexicalLang(string $namespace = '', string $lang = 'en_US'): void
    {
        try {
            // Switch to appropriate locale depending on $ns
            $set_lang = match ($namespace) {
                // Set locale with user prefs
                self::ADMIN_LOCALE => is_string($user_lang = $this->core->auth()->getInfo('user_lang')) ? $user_lang : $lang,

                // Set locale with blog params
                self::PUBLIC_LOCALE => is_string($blog_lang = $this->core->blog()->settings()->get('system')->get('lang')) ? $blog_lang : $lang,

                // Set locale with arg
                self::CUSTOM_LOCALE => $lang,
            };
        } catch (UnhandledMatchError) {
            // Default or unknown namespace, use only given language
            $set_lang = $lang;
        }

        self::$locale = $set_lang !== '' ? $set_lang : 'en_US';
        setlocale(LC_COLLATE, $set_lang);
    }

    public function lexicalCompare(string $a, string $b, string $namespace = '', string $lang = 'en_US'): int
    {
        $this->setLexicalLang($namespace, $lang);

        return $this->lexicalSortHelper($a, $b);
    }

    /**
     * Callback helper for lexical sort.
     */
    private function lexicalSortHelper(string $a, string $b): int
    {
        if (class_exists(\Collator::class) && !empty(self::$locale)) {
            self::$collators[self::$locale] ??= new \Collator(self::$locale);

            return (int) self::$collators[self::$locale]->compare(mb_strtolower($a), mb_strtolower($b));
        }

        // Will throw a deprecated notice on PHP 8.6 because of using strcoll
        // @phpstan-ignore function.deprecated (should be coped by Collator, see above)
        return strcoll(mb_strtolower($a), mb_strtolower($b));
    }
}
