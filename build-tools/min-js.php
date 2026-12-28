#!/usr/bin/env php
<?php

/**
 * @package Dotclear
 * @subpackage Core
 *
 * @copyright Olivier Meunier & Association Dotclear
 * @copyright AGPL-3.0
 */
$js = '';

try {
    $argv = is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [];
    $arg  = $argv[1] ?? null;
    $js   = is_string($arg) ? $arg : '';

    if ($js === '' || !is_file($js)) {
        throw new Exception(sprintf('File %s does not exist', $js));
    }

    require_once __DIR__ . '/Minifier.php';

    $content = file_get_contents($js);
    if ($content === false) {
        throw new Exception(sprintf('Unable to read file %s', $js));
    }

    $res = \JShrink\Minifier::minify($content, ['flaggedComments' => false]);

    if (($fp = fopen($js, 'wb')) === false) {
        throw new Exception(sprintf('Unable to open file %s', $js));
    }
    fwrite($fp, $res);
    fclose($fp);
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . ($js !== '' ? "($js)" : '') . "\n");
    exit(1);
}
