<?php

/**
 * This file implements rector.
 *
 * Run:
 * rector process --dry-run --memory-limit=8G
 *
 * Or:
 * rector process --clear-cache --dry-run --memory-limit=8G
 *
 * @author     Franck
 * @since      2023
 */

declare(strict_types=1);

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\CodingStyle\Rector\ClassMethod\MakeInheritedMethodVisibilitySameAsParentRector;
use Rector\CodingStyle\Rector\String_\SimplifyQuoteEscapeRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/admin',
        __DIR__ . '/inc',
        __DIR__ . '/locales',
        __DIR__ . '/plugins',
        __DIR__ . '/src',
        __DIR__ . '/themes',
        // PHPUnit
        __DIR__ . '/tests/unit',
    ])
    // PHP sets
    ->withPhpSets()
    // Prepared sets
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        //namedArgs: true
    )
    // Configure parallel (if too much code to analyze), see https://getrector.com/documentation/troubleshooting-parallel
    ->withParallel(
        240,    // Timeout in seconds (default = 120)
        8,      // Max number of processes (default = 16)
        5       // Job size (default = 10)
    )
    ->withCache(
        // ensure file system caching is used instead of in-memory
        cacheClass: FileCacheStorage::class,

        // specify a path that works locally as well as on CI job runners
        cacheDirectory: '/tmp/dotclear/core/rector'
    )
    ->withSkip([
        // codingStyle excluded rules:
        SimplifyQuoteEscapeRector::class,

        // Zip unit tests (need to have some methods public rather than protected/private)
        MakeInheritedMethodVisibilitySameAsParentRector::class => [
            __DIR__ . '/tests/unit/src/Helper/File/Zip/FileZipEdgeCasesTest.php',
            __DIR__ . '/tests/unit/src/Helper/File/Zip/UnzipTest.php',
        ],
    ])
;
