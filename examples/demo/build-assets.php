<?php

declare(strict_types=1);

/* Build the demo assets with the official Assets pipeline (run once, and after changing a resource). */

use GouveaTech\UiLive\Demo\AssetBuilder;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$manifest = (new AssetBuilder($root . '/build'))->build(__DIR__ . '/public/assets');
fwrite(STDOUT, 'Published ' . count($manifest->all()) . " demo assets to examples/demo/public/assets\n");
