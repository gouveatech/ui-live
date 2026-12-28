<?php

declare(strict_types=1);

/**
 * Installs the package as a consumer would: archives the committed HEAD with `git archive` (what GitHub serves
 * as the dist ZIP of a tag, honouring export-ignore), installs it in a temporary project with stable Packagist
 * dependencies only, checks the distributed file set, runs the example and a smoke test with the standard and
 * the authoritative class-map autoloader, then adds the optional integrations and loads them.
 * Commit first: uncommitted changes are not part of the archive. Usage: php scripts/consumer-check.php
 * (Adapted from gouveatech/ui scripts/consumer-check.php.)
 */

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-ui-live-consumer-' . bin2hex(random_bytes(4));
if (!mkdir($work . DIRECTORY_SEPARATOR . 'app', 0700, true)) {
    fwrite(STDERR, "Could not create the consumer directory.\n");
    exit(2);
}

/**
 * @param list<string> $command
 * @return array{int, string}
 */
function runCommand(array $command, string $cwd): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($process)) {
        fwrite(STDERR, 'Could not start: ' . $command[0] . "\n");
        exit(2);
    }
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out];
}

function failCheck(string $message, string $output = ''): never
{
    fwrite(STDERR, $message . "\n" . $output . "\n");
    exit(1);
}

function composerBinary(): string
{
    $names = PHP_OS_FAMILY === 'Windows' ? ['composer.bat', 'composer.cmd', 'composer.exe'] : ['composer'];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        foreach ($names as $name) {
            $candidate = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;
            if ($directory !== '' && is_file($candidate)) {
                return $candidate;
            }
        }
    }
    failCheck('Composer was not found on PATH.');
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }
    @rmdir($path);
}

$composer = composerBinary();
$zip = $work . DIRECTORY_SEPARATOR . 'ui-live.zip';
[$code, $out] = runCommand(['git', 'archive', '--format=zip', '--prefix=ui-live/', '--output=' . $zip, 'HEAD'], $root);
if ($code !== 0 || !is_file($zip)) {
    failCheck('git archive failed', $out);
}

$metadata = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($metadata) || !is_array($metadata['require'] ?? null) || !is_array($metadata['autoload'] ?? null) || !is_string($metadata['name'] ?? null)) {
    failCheck('composer.json lacks name, require or autoload');
}
$resources = (string) file_get_contents($root . '/src/UiLiveResources.php');
if (preg_match("/public const VERSION = '([0-9]+\\.[0-9]+\\.[0-9]+)'/", $resources, $versionMatch) !== 1) {
    failCheck('could not read the UI Live version');
}
$version = $versionMatch[1];
$consumer = [
    'name' => 'consumer/ui-live-check',
    'description' => 'Temporary consumer check for the GouveaTech UI Live archive.',
    'license' => 'MIT',
    'repositories' => [
        ['type' => 'package', 'package' => [
            'name' => $metadata['name'],
            'version' => $version,
            'dist' => ['type' => 'zip', 'url' => $zip],
            'require' => $metadata['require'],
            'autoload' => $metadata['autoload'],
        ]],
    ],
    'require' => [$metadata['name'] => $version],
    'minimum-stability' => 'stable',
    'prefer-stable' => true,
    'config' => ['allow-plugins' => false],
];
file_put_contents($work . '/app/composer.json', json_encode($consumer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
foreach ([
    'install' => [$composer, 'install', '--no-interaction', '--no-progress', '--prefer-dist'],
    'validate' => [$composer, 'validate', '--strict'],
    'audit' => [$composer, 'audit', '--locked', '--no-interaction'],
] as $step => $command) {
    [$code, $out] = runCommand($command, $work . '/app');
    if ($code !== 0) {
        failCheck('consumer ' . $step . ' failed', $out);
    }
    echo 'ok  composer ', $step, PHP_EOL;
}

$installed = $work . '/app/vendor/gouveatech/ui-live';
foreach (['src/UiLiveResources.php', 'src/Security/StateCodec.php', 'resources/js/ui-live.mjs', 'resources/css/gouveatech-ui-live.css', 'examples/basic-usage.php', 'examples/demo/src/DemoApp.php', 'README.md', 'LICENSE', 'SECURITY.md', 'CHANGELOG.md', 'docs/ARCHITECTURE.md', 'docs/THREAT-MODEL.md', 'docs/CONTRACTS.md', 'docs/ai/README.md', 'llms.txt'] as $expected) {
    if (!is_file($installed . '/' . $expected)) {
        failCheck('missing from the distributed package: ' . $expected);
    }
}
foreach (['tests', 'scripts', '.github', 'build', '.gt-browser', '.gt-agentes', 'composer.lock', 'phpunit.xml.dist', 'phpstan.neon.dist', 'docs/mission', 'vendor', 'examples/demo/public/assets', '.gtaudit-policy.json'] as $unexpected) {
    if (file_exists($installed . '/' . $unexpected)) {
        failCheck('must not be distributed: ' . $unexpected);
    }
}
echo "ok  distributed file set\n";

$smoke = <<<'PHP'
<?php
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';
use Composer\InstalledVersions;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\State\{Property, StateSchema, Values};
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\UiLiveResources;
$schema = new StateSchema(Property::int('n', 0, 0, 9));
$codec = new StateCodec(new StateKeyring(new StateKey('k', str_repeat('k', 32))));
$context = new LiveContext('app', 't', 'session:x');
$token = $codec->seal('smoke.c', Values::of($schema, ['n' => 4]), $context);
$checks = [
    'version' => UiLiveResources::VERSION === '__VERSION__',
    'runtime shipped' => str_contains((string) file_get_contents(UiLiveResources::runtimePath()), "const VERSION = '__VERSION__'"),
    'stylesheet shipped' => is_file(UiLiveResources::stylesheetPath()),
    'state round trip' => $codec->open($token, 'smoke.c', $schema, $context)->int('n') === 4,
    'tampering refused' => (static function () use ($codec, $token, $schema, $context): bool { try { $codec->open($token . 'x', 'smoke.c', $schema, $context); return false; } catch (\GouveaTech\UiLive\Security\StateRejectedException) { return true; } })(),
    'core comes with mvc' => InstalledVersions::isInstalled('gouveatech/core'),
    'optional integrations absent' => !InstalledVersions::isInstalled('gouveatech/authorization') && !InstalledVersions::isInstalled('gouveatech/multitenant') && !InstalledVersions::isInstalled('gouveatech/session') && !InstalledVersions::isInstalled('gouveatech/form-builder') && !InstalledVersions::isInstalled('gouveatech/minify'),
];
foreach ($checks as $name => $ok) { echo ($ok ? 'ok  ' : 'FAIL ') . $name . PHP_EOL; }
exit(in_array(false, $checks, true) ? 1 : 0);
PHP;
file_put_contents($work . '/app/smoke.php', str_replace('__VERSION__', $version, $smoke));

$runAll = static function (string $label) use ($work, $installed): void {
    foreach ([$work . '/app/smoke.php', $installed . '/examples/basic-usage.php'] as $script) {
        [$code, $out] = runCommand([PHP_BINARY, $script], $work . '/app');
        echo $out;
        if ($code !== 0) {
            failCheck($label . ': ' . basename($script) . ' failed from the installed package');
        }
    }
    echo 'ok  ', $label, PHP_EOL;
};
$runAll('standard autoload');
[$code, $out] = runCommand([$composer, 'dump-autoload', '--classmap-authoritative', '--no-interaction'], $work . '/app');
if ($code !== 0) {
    failCheck('authoritative class map failed', $out);
}
$runAll('authoritative class-map autoload');
[$code, $out] = runCommand([$composer, 'dump-autoload', '--no-interaction'], $work . '/app');
if ($code !== 0) {
    failCheck('restoring the standard autoloader failed', $out);
}

// The optional integrations, from stable Packagist releases only, then loaded through the installed package.
[$code, $out] = runCommand([$composer, 'require', 'gouveatech/authorization:^0.1.0 || ^0.2.1', 'gouveatech/multitenant:^0.1.0 || ^0.2.1', 'gouveatech/session:^0.1.1 || ^0.2.1', '--with-all-dependencies', '--no-interaction', '--no-progress', '--prefer-dist'], $work . '/app');
if ($code !== 0) {
    failCheck('optional integrations install failed', $out);
}
[$code, $out] = runCommand([$composer, 'audit', '--locked', '--no-interaction'], $work . '/app');
if ($code !== 0) {
    failCheck('consumer audit failed after the optional integrations', $out);
}
$integrations = <<<'PHP'
<?php
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';
$classes = [
    \GouveaTech\UiLive\Integration\Core\UiLiveServiceProvider::class,
    \GouveaTech\UiLive\Integration\Authorization\AuthorizationManagerAuthorizer::class,
    \GouveaTech\UiLive\Integration\Multitenant\TenantBinding::class,
    \GouveaTech\UiLive\Integration\Session\SessionBinding::class,
    \GouveaTech\UiLive\Integration\Mvc\LiveMvcComponent::class,
    \GouveaTech\UiLive\Integration\Assets\UiLiveAssets::class,
];
$missing = array_filter($classes, static fn (string $class): bool => !class_exists($class));
$tenant = \GouveaTech\UiLive\Integration\Multitenant\TenantBinding::of(new \GouveaTech\Multitenant\TenantContext(new \GouveaTech\Multitenant\Tenant(\GouveaTech\Multitenant\TenantId::fromText('aurora'))));
$build = (new \GouveaTech\Assets\AssetCompiler(\GouveaTech\UiLive\Integration\Assets\UiLiveAssets::sourceRoot()))->compile(\GouveaTech\UiLive\Integration\Assets\UiLiveAssets::catalog());
echo $missing === [] ? "ok  integrations load\n" : 'FAIL missing: ' . implode(', ', $missing) . "\n";
echo is_string($tenant) && $tenant !== '' ? "ok  tenant binding\n" : "FAIL tenant binding\n";
echo count($build->all()) === 2 ? "ok  assets compile\n" : "FAIL assets compile\n";
exit($missing === [] && is_string($tenant) && count($build->all()) === 2 ? 0 : 1);
PHP;
file_put_contents($work . '/app/integrations.php', $integrations);
foreach (['standard autoload with integrations' => false, 'authoritative autoload with integrations' => true] as $label => $authoritative) {
    if ($authoritative) {
        [$code, $out] = runCommand([$composer, 'dump-autoload', '--classmap-authoritative', '--no-interaction'], $work . '/app');
        if ($code !== 0) {
            failCheck('authoritative class map failed', $out);
        }
    }
    [$code, $out] = runCommand([PHP_BINARY, $work . '/app/integrations.php'], $work . '/app');
    echo $out;
    if ($code !== 0) {
        failCheck($label . ' failed');
    }
    echo 'ok  ', $label, PHP_EOL;
}

removeTree($work);
echo "consumer check passed\n";
