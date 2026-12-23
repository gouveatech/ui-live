<?php

declare(strict_types=1);

/*
 * Static check of every ES module shipped or used by the demo, without Node.js: the gouveatech/minify lexer must
 * tokenize it (balanced brackets, terminated strings, templates and regular expressions) and the token stream
 * must not use eval, the Function constructor, HTML string sinks, document.write, dynamic import() or string
 * timers. The runtime must keep its public exports and import nothing. Exit code 0 only when every module passes.
 */

use GouveaTech\UiLive\Tests\Support\ModuleAudit;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const RUNTIME_EXPORTS = ['Controller', 'cancel', 'morph', 'register', 'sanitize', 'start', 'stop', 'version', 'visit'];

$modules = [
    'resources/js/ui-live.mjs' => ['exports' => RUNTIME_EXPORTS, 'imports' => []],
    'examples/demo/assets/demo.mjs' => ['exports' => null, 'imports' => ['gouveatech-ui-live/ui-live.mjs']],
];
$failed = false;
foreach ($modules as $path => $expected) {
    $source = file_get_contents($root . '/' . $path);
    if (!is_string($source)) {
        fwrite(STDERR, "FAIL {$path}: unreadable\n");
        $failed = true;
        continue;
    }
    $audit = ModuleAudit::audit($source);
    $problems = $audit['problems'];
    if ($expected['exports'] !== null && $audit['exports'] !== $expected['exports']) {
        $problems[] = 'exports changed: ' . implode(', ', $audit['exports']);
    }
    if ($audit['imports'] !== $expected['imports']) {
        $problems[] = 'imports changed: ' . implode(', ', $audit['imports']);
    }
    if ($problems !== []) {
        fwrite(STDERR, "FAIL {$path}\n  - " . implode("\n  - ", $problems) . "\n");
        $failed = true;
        continue;
    }
    printf("ok   %s (%d tokens, exports: %s)\n", $path, $audit['tokens'], $audit['exports'] === [] ? '-' : implode(', ', $audit['exports']));
}
exit($failed ? 1 : 0);
