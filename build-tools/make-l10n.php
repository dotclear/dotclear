#!/usr/bin/env php
<?php

$license_block = <<<EOF
    /**
     * @package Dotclear
     *
     * @copyright Olivier Meunier & Association Dotclear
     */
    EOF;

require_once __DIR__ . '/../src/Interface/Helper/L10nInterface.php';
require_once __DIR__ . '/../src/Helper/L10n.php';

$argv = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
$arg  = $argv[1] ?? null;
$path = is_string($arg) && $arg !== '' ? $arg : getcwd();
if ($path === false) {
    fwrite(STDERR, "Unable to determine current working directory\n");
    exit(1);
}

$realPath = realpath($path);
if ($realPath === false) {
    fwrite(STDERR, sprintf("Invalid path: %s\n", $path));
    exit(1);
}

$cmd = 'find ' . escapeshellarg($realPath) . ' -type f -name \'*.po\' -not -path \'*demo*\'';
exec($cmd, $eres, $ret);

$res = [];

foreach ($eres as $f) {
    $dest = dirname($f) . '/' . basename($f, '.po') . '.lang.php';
    echo 'l10n file ' . $dest . ': ';

    if (Dotclear\Helper\L10n::generatePhpFileFromPo(dirname($f) . '/' . basename($f, '.po'), $license_block)) {
        echo 'OK';
    } else {
        echo 'FAILED';
    }
    echo "\n";
}
