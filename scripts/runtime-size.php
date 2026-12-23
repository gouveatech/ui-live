<?php

declare(strict_types=1);

/*
 * Measures the runtime and its stylesheet: raw bytes, minified with gouveatech/minify, and gzip level 9 of each.
 * The roadmap target for the runtime is about 10-15 KB minified; the measurement never fails the build on size
 * alone (security, accessibility and correctness come first), but it fails when the minified module no longer
 * passes the module audit, so the shipped minified form stays as safe as the source.
 * Usage: php scripts/runtime-size.php [--json]
 */

use GouveaTech\Minify\Minify;
use GouveaTech\UiLive\Tests\Support\ModuleAudit;
use GouveaTech\UiLive\UiLiveResources;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$files = ['runtime' => UiLiveResources::runtimePath(), 'stylesheet' => UiLiveResources::stylesheetPath()];
$report = [];
foreach ($files as $name => $path) {
    $raw = (string) file_get_contents($path);
    $minified = $name === 'runtime' ? Minify::js($raw) : Minify::css($raw);
    if ($name === 'runtime' && ModuleAudit::audit($minified)['problems'] !== []) {
        fwrite(STDERR, "The minified runtime no longer passes the module audit.\n");
        exit(1);
    }
    $report[$name] = [
        'raw' => strlen($raw),
        'raw_gzip' => strlen((string) gzencode($raw, 9)),
        'minified' => strlen($minified),
        'minified_gzip' => strlen((string) gzencode($minified, 9)),
    ];
}
$arguments = $_SERVER['argv'] ?? null;
if (is_array($arguments) && in_array('--json', $arguments, true)) {
    echo json_encode($report, JSON_PRETTY_PRINT), PHP_EOL;
    exit(0);
}
foreach ($report as $name => $sizes) {
    printf(
        "%-10s raw %6d B (gzip %5d B)  minified %6d B (gzip %5d B)\n",
        $name,
        $sizes['raw'],
        $sizes['raw_gzip'],
        $sizes['minified'],
        $sizes['minified_gzip'],
    );
}
