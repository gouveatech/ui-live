<?php

declare(strict_types=1);

/*
 * UI Live demo front controller. Run:
 *   php examples/demo/build-assets.php
 *   php -S 127.0.0.1:8090 -t examples/demo/public examples/demo/public/index.php
 * Synthetic data only. GT_UI_LIVE_DEMO_LAB=1 enables the laboratory routes used by the browser check.
 */

use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Factory\SapiRequestFactory;
use GouveaTech\UiLive\Demo\DemoApp;
use GouveaTech\UiLive\Demo\DemoKeys;
use GouveaTech\UiLive\Demo\NativeDemoSession;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;

$path = parse_url(is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_string($path) && str_starts_with($path, '/assets/') && is_file(__DIR__ . $path)) {
    return false; // the built-in server serves the published, content-hashed assets itself
}

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$factory = new Psr17Factory();
$request = (new SapiRequestFactory(new ServerRequestCreator($factory, $factory, $factory, $factory), 262_144))->fromGlobals();
$app = new DemoApp(
    new NativeDemoSession(),
    DemoKeys::load(dirname(__DIR__, 3) . '/build/demo'),
    __DIR__ . '/assets',
    getenv('GT_UI_LIVE_DEMO_LAB') === '1',
);
(new SapiResponseEmitter())->emit($app->handle($request), $request->getMethod());
