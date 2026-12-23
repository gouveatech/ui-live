<?php

declare(strict_types=1);

/*
 * Real-browser homologation of UI Live, driven from PHP over the Chrome DevTools Protocol (no Node.js). It
 * builds and serves the demo (laboratory mode) on a loopback port and checks:
 *   - 8 widths x light/dark schemes x pages of both tenants: no horizontal overflow, stylesheets applied,
 *     theme and tenant colours equal to the Design System values, WCAG AA text and control contrast, zero
 *     CSP violations, console errors or exceptions under a strict CSP; a pinned theme overrides the scheme;
 *   - live components: actions by click and by keyboard, focus and element identity kept across morphs,
 *     writable fields, tampered state rejected with accessible feedback, authorization per action;
 *   - frames: partial navigation, pagination, dynamic search while typing (focus kept), history back and
 *     forward, form validation inside a frame, redirect after POST, out-of-order responses, cancellation,
 *     server errors with retry, frame exit by X-GT-Visit;
 *   - controllers: connect/disconnect, declarative events bound once, listeners removed on disconnect;
 *   - a hostile fragment: scripts, handlers, javascript: URLs, base/meta and SVG images neutralised;
 *   - every essential flow with JavaScript disabled; reduced motion; forced colours; keyboard order.
 * Exit code 0 only when every check passes. Report: build/browser/report.json; screenshots alongside.
 */

use GouveaTech\DesignSystem\Mode;
use GouveaTech\DesignSystem\ThemeSet;
use GouveaTech\Ui\Theme\TenantThemes;
use GouveaTech\UiLive\Demo\AssetBuilder;
use GouveaTech\UiLive\Demo\Themes;
use GouveaTech\UiLive\Tests\Browser\BrowserRetryPolicy;
use GouveaTech\UiLive\Tests\Browser\Chrome;
use GouveaTech\UiLive\Tests\Browser\DevTools;
use GouveaTech\UiLive\Tests\Browser\PhpServerDiagnostics;
use GouveaTech\UiLive\Tests\Browser\Probes;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

const WIDTHS = [320, 390, 768, 1024, 1280, 1440, 1600, 1920];

$configuredOutput = getenv('GT_UI_LIVE_BROWSER_OUTPUT_DIR');
$output = is_string($configuredOutput) && $configuredOutput !== '' ? $configuredOutput : $root . '/build/browser';
if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
    fwrite(STDERR, "Cannot create browser output directory\n");
    exit(2);
}
/** @var list<string> $failures */
$failures = [];
/** @var array{checks: array<string, mixed>, failures: list<string>, browser?: string, passed?: int} $report */
$report = ['checks' => [], 'failures' => []];
$passed = 0;

$fail = static function (string $check, string $detail) use (&$failures): void {
    $failures[] = $check . ': ' . $detail;
};
$assert = static function (bool $condition, string $check, string $detail = 'failed') use (&$failures, &$passed): void {
    if ($condition) {
        $passed++;
        return;
    }
    $failures[] = $check . ': ' . $detail;
};
$record = static function (string $check, mixed $data) use (&$report): void {
    $report['checks'][$check] = $data;
};

/** @return array<string, mixed> */
$asArray = static function (mixed $value): array {
    $result = [];
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }
    }
    return $result;
};
$text = static fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
/** @param array<string, mixed> $values */
$is = static fn (array $values, string $key, mixed $expected): bool => array_key_exists($key, $values) && $values[$key] === $expected;
$step = 'start';
$rgb = static function (ThemeSet $themes, Mode $mode, string $token): string {
    $color = $themes->theme($mode)->color($token);
    return 'rgb(' . $color->red . ', ' . $color->green . ', ' . $color->blue . ')';
};
$base = ThemeSet::defaults();
$tenants = TenantThemes::fromConfig(Themes::TENANTS);
$expected = static function (?string $tenant, Mode $mode, string $token) use ($base, $tenants, $rgb): string {
    return $rgb($tenant === null ? $base : $tenants->get($tenant)->themes, $mode, $token);
};

// Build the demo assets and serve the demo in laboratory mode on a free loopback port.
$port = (static function (): int {
    $configured = getenv('GT_BROWSER_PORT');
    if (is_string($configured) && ctype_digit($configured)) {
        return (int) $configured;
    }
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    if ($probe === false) {
        throw new RuntimeException('No free port.');
    }
    $name = (string) stream_socket_get_name($probe, false);
    fclose($probe);
    return (int) substr($name, strrpos($name, ':') + 1);
})();
(new AssetBuilder($root . '/build'))->build($root . '/examples/demo/public/assets');
$configuredProfileRoot = getenv('GT_UI_LIVE_BROWSER_PROFILE_ROOT');
$profileRoot = is_string($configuredProfileRoot) && $configuredProfileRoot !== '' ? $configuredProfileRoot : $root . '/.gt-browser';
$serverLog = $output . DIRECTORY_SEPARATOR . 'php-server.log';
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$environment = getenv();
$environment['GT_UI_LIVE_DEMO_LAB'] = '1';
$public = $root . '/examples/demo/public';
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public, $public . '/index.php'], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $serverLog, 'w']], $pipes, $root, $environment);
if (!is_resource($server)) {
    fwrite(STDERR, "Cannot start the PHP server\n");
    exit(2);
}
$baseUrl = 'http://127.0.0.1:' . $port;
$deadline = microtime(true) + 15;
while (@file_get_contents($baseUrl . '/') === false) {
    if (microtime(true) > $deadline) {
        proc_terminate($server);
        fwrite(STDERR, "The PHP server did not start\n");
        exit(2);
    }
    usleep(100_000);
}

$chrome = null;

/** @param list<array{name: string, value: string}> $extra */
$emulate = static function (DevTools $tools, int $width, string $scheme, bool $scripts = true, array $extra = []): void {
    $tools->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => array_merge([['name' => 'prefers-color-scheme', 'value' => $scheme]], $extra)]);
    $tools->scripts($scripts);
};
// $expected: regular expressions of problems that the scenario itself provokes
$problemsOf = static function (DevTools $tools, string $check, string ...$expected) use ($fail): void {
    foreach ($tools->problems() as $problem) {
        foreach ($expected as $pattern) {
            if (preg_match($pattern, $problem['text']) === 1) {
                continue 2;
            }
        }
        $fail($check, $problem['kind'] . ' ' . substr($problem['text'], 0, 240));
    }
};
$screenshot = static function (DevTools $tools, string $name) use ($output): void {
    $shot = $tools->call('Page.captureScreenshot', ['format' => 'png', 'captureBeyondViewport' => false]);
    $data = is_string($shot['data'] ?? null) ? base64_decode($shot['data'], true) : false;
    if (is_string($data)) {
        file_put_contents($output . DIRECTORY_SEPARATOR . $name . '.png', $data);
    }
};

try {
    $chrome = Chrome::launch(Chrome::find(), $profileRoot);
    $report['browser'] = $chrome->browserVersion();
    $tools = $chrome->tools;
    $tools->openPage();
    // Small helper: run an async function body in the page and return its JSON value.
    $js = static fn (string $body): mixed => $tools->evaluate('(async () => { const q = (s) => document.querySelector(s); const sleep = (ms) => new Promise((r) => setTimeout(r, ms)); ' . $body . ' })()');
    $until = static fn (string $condition, int $ms = 4000): string => 'for (let i = 0; i < ' . (int) ($ms / 25) . ' && !(' . $condition . '); i++) await sleep(25);';
    $navigations = static fn (): string => 'performance.getEntriesByType("navigation").length';

    $step = 'section 1';
    // 1. Layout, themes, tenants, contrast and CSP across the width matrix -------------------------------
    $pages = [['/', null], ['/t/aurora', 'aurora'], ['/t/boreal', 'boreal'], ['/t/aurora/clientes', 'aurora'], ['/t/boreal/clientes?q=teste', 'boreal'], ['/t/boreal/contato', 'boreal'], ['/t/aurora/laboratorio', 'aurora']];
    $matrix = [];
    /** @var list<string> $retries */
    $retries = [];
    foreach ($pages as [$path, $tenant]) {
        foreach (['light', 'dark'] as $scheme) {
            foreach (WIDTHS as $width) {
                $check = 'layout ' . $path . ' ' . $scheme . ' ' . $width;
                for ($attempt = 1; ; $attempt++) {
                    $emulate($tools, $width, $scheme);
                    $tools->navigate($baseUrl . $path);
                    $m = $asArray($tools->evaluate(Probes::measure()));
                    $pageProblems = $tools->problems();
                    $transient = array_filter($pageProblems, static fn (array $problem): bool => BrowserRetryPolicy::isKnownHostSocketExhaustion($problem['text']));
                    if ($attempt === 1 && $pageProblems !== [] && count($transient) === count($pageProblems)) {
                        $retries[] = $check . ': ' . substr($pageProblems[0]['text'], 0, 160);
                        continue;
                    }
                    break;
                }
                foreach ($pageProblems as $problem) {
                    $fail($check, $problem['kind'] . ' ' . substr($problem['text'], 0, 240));
                }
                $mode = $scheme === 'dark' ? Mode::Dark : Mode::Light;
                $contrast = is_array($m['contrast'] ?? null) ? $m['contrast'] : [];
                $boundaries = is_array($m['boundaries'] ?? null) ? $m['boundaries'] : [];
                $matrix[] = ['page' => $path, 'scheme' => $scheme, 'width' => $width, 'scrollWidth' => $m['scrollWidth'] ?? null, 'contrastFailures' => count($contrast)];
                $assert(($m['viewport'] ?? 0) === $width, $check, 'viewport is ' . json_encode($m['viewport'] ?? null));
                $assert(($m['scrollWidth'] ?? PHP_INT_MAX) <= ($m['viewport'] ?? 0), $check, 'horizontal overflow ' . json_encode($m['scrollWidth'] ?? null) . ' ' . json_encode($m['offenders'] ?? []));
                $assert(($m['stylesheets'] ?? 0) >= ($tenant === null ? 5 : 6), $check, 'stylesheets applied: ' . json_encode($m['stylesheets'] ?? null));
                $assert(($m['bodyBackground'] ?? '') === $expected($tenant, $mode, '--gt-color-page'), $check, 'page colour ' . json_encode($m['bodyBackground'] ?? null));
                $assert(($m['bodyColor'] ?? '') === $expected($tenant, $mode, '--gt-color-text'), $check, 'text colour ' . json_encode($m['bodyColor'] ?? null));
                $assert(($m['buttonBackground'] ?? '') === $expected($tenant, $mode, '--gt-color-action-bg'), $check, 'action colour ' . json_encode($m['buttonBackground'] ?? null) . ' expected ' . $expected($tenant, $mode, '--gt-color-action-bg'));
                $assert($contrast === [], $check, 'text contrast below WCAG AA ' . json_encode($contrast));
                $assert($boundaries === [], $check, 'control boundary contrast below 3:1 ' . json_encode($boundaries));
                $assert($js('return document.documentElement.classList.contains("gt-live-js");') === true, $check, 'runtime did not start');
                if (in_array($width, [320, 1440], true)) {
                    $screenshot($tools, 'layout-' . trim(str_replace(['/', '?', '='], '-', $path), '-') . '-' . $scheme . '-' . $width);
                }
            }
        }
    }
    $record('layout', ['pages' => count($pages), 'widths' => WIDTHS, 'measurements' => count($matrix), 'retries' => $retries, 'matrix' => $matrix]);

    $step = 'section 2';
    // 2. Pinned theme (server-side preference) overrides the system scheme --------------------------------
    $emulate($tools, 1280, 'light');
    $tools->navigate($baseUrl . '/t/aurora');
    $js('const f = q("form[data-fb-form=tema]"); f.querySelector("select").value = "dark"; f.requestSubmit(); return true;');
    $tools->waitFor('Page.loadEventFired');
    $tools->settle();
    $pinned = $asArray($tools->evaluate(Probes::measure()));
    $assert(($pinned['bodyBackground'] ?? '') === $expected('aurora', Mode::Dark, '--gt-color-page'), 'theme pinned dark', 'page colour ' . json_encode($pinned['bodyBackground'] ?? null));
    $assert(($pinned['contrast'] ?? []) === [], 'theme pinned dark', 'contrast ' . json_encode($pinned['contrast'] ?? null));
    $js('const f = q("form[data-fb-form=tema]"); f.querySelector("select").value = "auto"; f.requestSubmit(); return true;');
    $tools->waitFor('Page.loadEventFired');
    $tools->settle();
    $problemsOf($tools, 'theme pinned');

    $step = 'section 3';
    // 3. Live components with JavaScript ----------------------------------------------------------------
    $emulate($tools, 1280, 'light');
    $tools->navigate($baseUrl . '/t/aurora');
    $live = $asArray($js(
        'const nav = ' . $navigations() . '; const root = q("#counter"); const select = root.querySelector("select");'
        . 'const inc = () => q("#counter button[value=increment]"); const value = () => q("#counter [data-testid=counter-value]").textContent;'
        . 'inc().click(); ' . $until('value() === "1"')
        . 'const afterClick = value(); select.focus(); select.value = "5"; select.dispatchEvent(new Event("change", { bubbles: true }));'
        . $until('q("#counter").getAttribute("data-gt-state") !== "loading" && q("#counter select option[value=\'5\']").selected', 3000) . 'await sleep(150);'
        . 'const focusKept = document.activeElement === select && q("#counter select") === select;'
        . 'inc().click(); ' . $until('value() === "6"')
        . 'return { afterClick, afterStep: value(), focusKept, sameRoot: q("#counter") === root, sameSelect: q("#counter select") === select, reloads: ' . $navigations() . ' - nav, busy: root.getAttribute("aria-busy") };',
    ));
    $record('live counter', $live);
    $assert(($live['afterClick'] ?? '') === '1', 'live action by click', json_encode($live) ?: '');
    $assert(($live['afterStep'] ?? '') === '6', 'live writable field', json_encode($live) ?: '');
    $assert(($live['focusKept'] ?? false) === true && ($live['sameSelect'] ?? false) === true && ($live['sameRoot'] ?? false) === true, 'live focus and identity', json_encode($live) ?: '');
    $assert(($live['reloads'] ?? 1) === 0, 'live without reload', json_encode($live) ?: '');
    $assert($is($live, 'busy', null) || $is($live, 'busy', 'false'), 'live busy state cleared', json_encode($live) ?: '');

    // Keyboard: Enter on a focused action button runs it and focus stays on the same button.
    $js('q("#counter button[value=increment]").focus(); return true;');
    $tools->press('Enter');
    $keyboard = $asArray($js($until('q("#counter [data-testid=counter-value]").textContent === "11"') . 'return { value: q("#counter [data-testid=counter-value]").textContent, focus: document.activeElement && document.activeElement.value };'));
    $assert(($keyboard['value'] ?? '') === '11' && ($keyboard['focus'] ?? '') === 'increment', 'live action by keyboard', json_encode($keyboard) ?: '');

    // Enter in a writable field refreshes (hidden default button), never runs an action.
    // Forbidden action (viewer) and tampered state: accessible feedback in the component's status region.
    $forbidden = $asArray($js(
        'q("#approvals button[value=\'approve?order=101\']").click();'
        . $until('q("#approvals [data-gt-live-status]").textContent.trim() !== ""')
        . 'const status = q("#approvals [data-gt-live-status]"); return { text: status.textContent.trim(), role: status.querySelector("[role=alert]") ? "alert" : status.getAttribute("role"), badge: q("#approvals .gt-ui-badge").textContent };',
    ));
    $assert(str_contains($text($forbidden['text'] ?? ''), 'permissão') && ($forbidden['badge'] ?? '') === 'Pendente', 'live forbidden action', json_encode($forbidden) ?: '');
    $tampered = $asArray($js(
        'const field = q("#counter input[name=_gt_live_state]"); field.value = field.value.slice(0, -2) + (field.value.endsWith("A") ? "BB" : "AA");'
        . 'q("#counter button[value=increment]").click();'
        . $until('q("#counter [data-gt-live-status]").textContent.trim() !== ""')
        . 'return { text: q("#counter [data-gt-live-status]").textContent.trim(), value: q("#counter [data-testid=counter-value]").textContent, alert: !!q("#counter [data-gt-live-status] [role=alert], #counter [data-gt-live-status].gt-live-error, #counter [data-gt-live-error]") };',
    ));
    $assert(($tampered['value'] ?? '') === '11' && $text($tampered['text'] ?? '') !== '', 'live tampered state rejected', json_encode($tampered) ?: '');
    // The refused requests answer 403 (forbidden) and 400 (tampered state): the browser logs them as failed loads.
    $problemsOf($tools, 'live components', '/status of 40[03]/');

    // Manager role: the same action is authorized and the morph keeps the other orders (keyed list).
    $js('const f = q("form[data-fb-form=papel]"); f.querySelector("select").value = "manager"; f.requestSubmit(); return true;');
    $tools->waitFor('Page.loadEventFired');
    $tools->settle();
    $approved = $asArray($js(
        'const keep = q("#approvals [data-gt-key=order-102]"); q("#approvals button[value=\'approve?order=101\']").click();'
        . $until('q("#approvals [data-gt-key=order-101] .gt-ui-badge").textContent === "Aprovado"')
        . 'return { badge: q("#approvals [data-gt-key=order-101] .gt-ui-badge").textContent, kept: q("#approvals [data-gt-key=order-102]") === keep };',
    ));
    $assert(($approved['badge'] ?? '') === 'Aprovado' && ($approved['kept'] ?? false) === true, 'live authorized action', json_encode($approved) ?: '');
    $js('const f = q("form[data-fb-form=papel]"); f.querySelector("select").value = "viewer"; f.requestSubmit(); return true;');
    $tools->waitFor('Page.loadEventFired');
    $tools->settle();

    $step = 'section 4';
    // 4. Frames: panel refresh, search while typing, pagination, history -------------------------------
    $panel = $asArray($js(
        'const nav = ' . $navigations() . '; const before = location.href; q("#panel a").click();'
        . $until('q("#panel").textContent.includes("#1")')
        . 'return { updated: q("#panel").textContent.includes("#1"), url: location.href === before, reloads: ' . $navigations() . ' - nav };',
    ));
    $assert(($panel['updated'] ?? false) === true && ($panel['url'] ?? false) === true && ($panel['reloads'] ?? 1) === 0, 'frame panel refresh', json_encode($panel) ?: '');

    $tools->navigate($baseUrl . '/t/aurora/clientes');
    $js('q("input[name=q]").focus(); return true;');
    $tools->type('ana');
    $search = $asArray($js(
        $until('location.search.includes("q=ana")', 5000) . $until('q("#customers").getAttribute("data-gt-state") !== "loading"')
        . 'return { url: location.search, summary: q("[data-testid=customers-summary]").textContent, focus: document.activeElement && document.activeElement.name, value: q("input[name=q]").value, rows: document.querySelectorAll("[data-testid=customers-rows] tr").length };',
    ));
    $record('search', $search);
    $assert(str_contains($text($search['url'] ?? ''), 'q=ana') && str_contains($text($search['summary'] ?? ''), '“ana”'), 'frame search while typing', json_encode($search) ?: '');
    $assert(($search['focus'] ?? '') === 'q' && ($search['value'] ?? '') === 'ana', 'frame search keeps focus and value', json_encode($search) ?: '');

    $tools->navigate($baseUrl . '/t/aurora/clientes');
    $paging = $asArray($js(
        'const nav = ' . $navigations() . '; const first = q("[data-testid=customers-rows] tr th").textContent;'
        . 'q("#customers a[href*=\'pagina=2\']").click();' . $until('location.search.includes("pagina=2")') . $until('q("#customers").getAttribute("data-gt-state") !== "loading"')
        . 'const second = q("[data-testid=customers-rows] tr th").textContent; history.back();'
        . $until('!location.search.includes("pagina=2") && q("[data-testid=customers-rows] tr th").textContent === first')
        . 'const back = q("[data-testid=customers-rows] tr th").textContent; history.forward();'
        . $until('location.search.includes("pagina=2") && q("[data-testid=customers-rows] tr th").textContent === second')
        . 'return { first, second, back, forward: q("[data-testid=customers-rows] tr th").textContent, reloads: ' . $navigations() . ' - nav };',
    ));
    $record('history', $paging);
    $assert(($paging['first'] ?? '') !== ($paging['second'] ?? ''), 'frame pagination', json_encode($paging) ?: '');
    $assert(($paging['back'] ?? '') === ($paging['first'] ?? '-') && ($paging['forward'] ?? '') === ($paging['second'] ?? '-'), 'frame history back and forward', json_encode($paging) ?: '');
    $assert(($paging['reloads'] ?? 1) === 0, 'frame history without reload', json_encode($paging) ?: '');

    // Out-of-order responses: a slow request started first must never overwrite a faster, newer one.
    $tools->navigate($baseUrl . '/t/aurora/clientes');
    $order = $asArray($js(
        'const live = await import("gouveatech-ui-live/ui-live.mjs");'
        . 'const slow = live.visit("/t/aurora/clientes?q=Teste&atraso=1200", { frame: "customers" }); await sleep(100);'
        . 'const fast = live.visit("/t/aurora/clientes?q=Bruno", { frame: "customers" });'
        . 'const results = await Promise.all([slow, fast]); await sleep(1300);'
        . 'return { results, summary: q("[data-testid=customers-summary]").textContent };',
    ));
    $assert(($order['results'] ?? null) === [false, true] && str_contains($text($order['summary'] ?? ''), '“Bruno”'), 'frame stale response ignored', json_encode($order) ?: '');

    // Cancellation: a slow request cancelled by the user leaves the frame as it was and not busy.
    $cancel = $asArray($js(
        'const live = await import("gouveatech-ui-live/ui-live.mjs"); const before = q("[data-testid=customers-summary]").textContent;'
        . 'const pending = live.visit("/t/aurora/clientes?q=Ana&atraso=1500", { frame: "customers" }); await sleep(150);'
        . 'const busy = q("#customers").getAttribute("aria-busy"); const cancelled = live.cancel("customers"); const result = await pending; await sleep(1600);'
        . 'return { busy, cancelled, result, same: q("[data-testid=customers-summary]").textContent === before, after: q("#customers").getAttribute("aria-busy"), state: q("#customers").getAttribute("data-gt-state") };',
    ));
    $assert(($cancel['busy'] ?? '') === 'true' && ($cancel['cancelled'] ?? false) === true && ($cancel['result'] ?? true) === false && ($cancel['same'] ?? false) === true, 'frame request cancelled', json_encode($cancel) ?: '');
    $assert(($is($cancel, 'after', null) || $is($cancel, 'after', 'false')) && !$is($cancel, 'state', 'loading') && array_key_exists('state', $cancel), 'frame cancel clears busy state', json_encode($cancel) ?: '');
    $problemsOf($tools, 'frames');

    // Contact form inside a frame: server validation (422) and redirect after a valid POST, no reload.
    $tools->navigate($baseUrl . '/t/boreal/contato');
    $contact = $asArray($js(
        'const nav = ' . $navigations() . '; q("#contact button[type=submit]").click();'
        . $until('q("#contact .gt-ui-field-error")') . 'const errors = document.querySelectorAll("#contact .gt-ui-field-error").length;'
        . 'const set = (n, v) => { const f = q("#contact [name=" + n + "]"); f.value = v; }; set("name", "Ana Teste"); set("email", "ana@example.test"); set("subject", "suporte"); set("message", "Mensagem fictícia com acentuação: ção, é, ü.");'
        . 'q("#contact button[type=submit]").click();' . $until('q("#contact").textContent.includes("Obrigado")', 5000)
        . 'return { errors, success: q("#contact").textContent.includes("Obrigado, Ana Teste"), reloads: ' . $navigations() . ' - nav, url: location.pathname };',
    ));
    $record('contact', $contact);
    $assert(($contact['errors'] ?? 0) >= 3, 'frame form validation', json_encode($contact) ?: '');
    $assert(($contact['success'] ?? false) === true && ($contact['reloads'] ?? 1) === 0 && ($contact['url'] ?? '') === '/t/boreal/contato', 'frame redirect after POST', json_encode($contact) ?: '');
    $problemsOf($tools, 'contact', '/status of 422/');

    $step = 'section 5';
    // 5. Laboratory: hostile fragment, server error with retry, controllers, frame exit -------------------
    $tools->navigate($baseUrl . '/t/aurora/laboratorio');
    $hostile = $asArray($js(
        'q("[data-testid=lab-load-hostile]").click();' . $until('q("[data-testid=lab-hostile]")') . 'await sleep(200);'
        . 'return { loaded: !!q("[data-testid=lab-hostile]"), pwned: window.gtPwned === undefined ? null : String(window.gtPwned),'
        . ' active: document.querySelectorAll("#lab script, #lab iframe, #lab object, #lab embed, base, meta[http-equiv]").length,'
        . ' handlers: Array.from(document.querySelectorAll("#lab *")).filter((el) => Array.from(el.attributes).some((a) => /^on/i.test(a.name))).length,'
        . ' jsUrls: Array.from(document.querySelectorAll("#lab *")).filter((el) => Array.from(el.attributes).some((a) => /^\s*(javascript|vbscript):/i.test(a.value))).length,'
        . ' svgImage: q("[data-testid=lab-svg-img]").getAttribute("src"), gifImage: (q("[data-testid=lab-img]").getAttribute("src") || "").slice(0, 14),'
        . ' srcset: q("[data-testid=lab-srcset-img]").getAttribute("srcset"), srcsetRequests: performance.getEntriesByType("resource").filter((entry) => entry.name.includes("gt-ui-live-srcset=1")).length,'
        . ' styles: document.querySelectorAll("#lab style, #lab [style]").length, styleRequests: performance.getEntriesByType("resource").filter((entry) => /gt-ui-live-(style|inline-style)=1/.test(entry.name)).length,'
        . ' iframeRequests: performance.getEntriesByType("resource").filter((entry) => entry.name.includes("gt-ui-live-iframe=1")).length, baseURI: document.baseURI };',
    ));
    $record('hostile fragment', $hostile);
    $assert(($hostile['loaded'] ?? false) === true && $is($hostile, 'pwned', null), 'xss fragment: no script ran', json_encode($hostile) ?: '');
    $assert(($hostile['active'] ?? 1) === 0 && ($hostile['handlers'] ?? 1) === 0 && ($hostile['jsUrls'] ?? 1) === 0, 'xss fragment: active content removed', json_encode($hostile) ?: '');
    $assert($is($hostile, 'svgImage', null) && ($hostile['gifImage'] ?? '') === 'data:image/gif' && str_starts_with($text($hostile['baseURI'] ?? ''), $baseUrl), 'xss fragment: urls and base', json_encode($hostile) ?: '');
    $assert($is($hostile, 'srcset', null) && ($hostile['srcsetRequests'] ?? 1) === 0, 'xss fragment: responsive image URLs removed without requests', json_encode($hostile) ?: '');
    $assert(($hostile['styles'] ?? 1) === 0 && ($hostile['styleRequests'] ?? 1) === 0, 'xss fragment: CSS removed without requests', json_encode($hostile) ?: '');
    $assert(($hostile['iframeRequests'] ?? 1) === 0, 'DOMParser: removed iframe caused no request before sanitation', json_encode($hostile) ?: '');
    // Parsing the fragment applies the page CSP to its <base>: the browser blocks and reports it before the
    // runtime removes the element. That report is the second line of defence working, so it is expected here.
    $problemsOf($tools, 'hostile fragment', '/base-uri/', '/"violatedDirective":"base-uri"/', '/style-src/', '/frame-src/');

    $trustedTypes = $asArray($js(
        'const meta = document.createElement("meta"); meta.httpEquiv = "Content-Security-Policy"; meta.content = "require-trusted-types-for \'script\'"; document.head.append(meta);'
        . 'let blocked = false; try { new DOMParser().parseFromString("<p>synthetic</p>", "text/html"); } catch (error) { blocked = error instanceof TypeError; }'
        . 'meta.remove(); return { supported: !!window.trustedTypes, blocked };',
    ));
    $record('Trusted Types limit', $trustedTypes);
    $assert(($trustedTypes['supported'] ?? false) === true && ($trustedTypes['blocked'] ?? false) === true, 'Trusted Types blocks the raw DOMParser sink', json_encode($trustedTypes) ?: '');
    $problemsOf($tools, 'Trusted Types limit', '/require-trusted-types-for/', '/TrustedHTML/');

    $tools->navigate($baseUrl . '/t/aurora/laboratorio');
    $failure = $asArray($js(
        'q("[data-testid=lab-fail]").click();' . $until('q("#lab [role=alert]")')
        . 'const alert = q("#lab [role=alert]"); return { text: alert ? alert.textContent : "", retry: !!(alert && alert.querySelector("a[href$=\'/laboratorio/falha\']")), kept: !!q("[data-testid=lab-initial]") };',
    ));
    $assert(str_contains($text($failure['text'] ?? ''), 'Não foi possível') && ($failure['retry'] ?? false) === true && ($failure['kept'] ?? false) === true, 'frame server error with retry', json_encode($failure) ?: '');
    // The 500 is logged by the browser as a failed resource load; it is the scenario under test.
    $tools->problems();

    $tools->navigate($baseUrl . '/t/aurora/laboratorio');
    $controllers = $asArray($js(
        'const button = q("[data-testid=probe-hit]"); const start = { ...window.gtProbe }; button.click();'
        . 'button.setAttribute("data-gt-action", "noop->probe#hit"); await sleep(50); button.click(); const afterRemoved = window.gtProbe.hits;'
        . 'button.removeAttribute("data-gt-action"); await sleep(50); button.click(); const afterAttributeRemoved = window.gtProbe.hits;'
        . 'button.setAttribute("data-gt-action", "click->probe#hit"); await sleep(50); button.click(); const counted = q("[data-testid=probe-count]").textContent; window.gtLabButton = button;'
        . 'q("[data-testid=probe]").remove(); await sleep(50); button.click();'
        . 'return { start, afterRemoved, afterAttributeRemoved, counted, end: { ...window.gtProbe } };',
    ));
    $listeners = $tools->call('Runtime.evaluate', ['expression' => 'window.gtLabButton', 'returnByValue' => false]);
    $objectId = $asArray($listeners['result'] ?? null)['objectId'] ?? null;
    $remaining = is_string($objectId) ? $tools->call('DOMDebugger.getEventListeners', ['objectId' => $objectId]) : [];
    $record('controllers', $controllers + ['listenersAfterDisconnect' => is_array($remaining['listeners'] ?? null) ? count($remaining['listeners']) : null]);
    $start = $asArray($controllers['start'] ?? null);
    $end = $asArray($controllers['end'] ?? null);
    $assert(($start['connects'] ?? 0) === 1 && ($start['disconnects'] ?? 1) === 0, 'controller connect', json_encode($controllers) ?: '');
    $assert(($controllers['afterRemoved'] ?? 0) === 1 && ($controllers['afterAttributeRemoved'] ?? 0) === 1 && ($controllers['counted'] ?? '') === '2' && ($end['hits'] ?? 0) === 2, 'controller actions follow current descriptors', json_encode($controllers) ?: '');
    $assert(($end['disconnects'] ?? 0) === 1 && is_array($remaining['listeners'] ?? null) && count($remaining['listeners']) === 0, 'controller listeners removed on disconnect', json_encode($remaining) ?: '');
    $problemsOf($tools, 'controllers');

    $uploads = $asArray($js(
        'const live = await import("gouveatech-ui-live/ui-live.mjs"); const root = document.createElement("section"); root.id = "audit-upload"; root.setAttribute("data-gt-live", "");'
        . 'const form = document.createElement("form"); form.setAttribute("data-gt-live-form", ""); form.action = location.pathname; const file = document.createElement("input"); file.type = "file"; file.name = "attachment";'
        . 'const transfer = new DataTransfer(); transfer.items.add(new File(["synthetic"], "evidence.txt", { type: "text/plain" })); file.files = transfer.files; form.append(file);'
        . 'const submit = document.createElement("button"); submit.type = "submit"; form.append(submit); root.append(form); document.body.append(root); let calls = 0; const nativeFetch = window.fetch;'
        . 'window.fetch = () => { calls++; return new Promise((resolve) => setTimeout(() => resolve(new Response("", { headers: { "Content-Type": "text/html" } })), 50)); };'
        . 'let prevented = null; window.addEventListener("submit", (event) => { prevented = event.defaultPrevented; event.preventDefault(); }, { once: true }); form.requestSubmit(submit); await sleep(30); const result = { prevented, calls };'
        . 'live.stop(); await sleep(80); window.fetch = nativeFetch; root.remove(); live.start(); return result;',
    ));
    $record('live uploads', $uploads);
    $assert(($uploads['prevented'] ?? true) === false && ($uploads['calls'] ?? 1) === 0, 'file submissions keep native upload path', json_encode($uploads) ?: '');

    $lifecycle = $asArray($js(
        'const live = await import("gouveatech-ui-live/ui-live.mjs"); const root = document.createElement("section"); root.id = "audit-live"; root.setAttribute("data-gt-live", "");'
        . 'root.setAttribute("data-gt-live-writable", "name"); root.setAttribute("data-gt-live-debounce", "100"); const form = document.createElement("form"); form.setAttribute("data-gt-live-form", ""); form.action = location.pathname;'
        . 'const input = document.createElement("input"); input.name = "name"; input.value = "synthetic"; form.append(input); const refresh = document.createElement("button"); refresh.type = "submit"; refresh.name = "_gt_live_action"; refresh.value = "$refresh"; form.append(refresh); root.append(form); document.body.append(root);'
        . 'let calls = 0; let signal = null; const nativeFetch = window.fetch; window.fetch = (_url, options) => { calls++; signal = options.signal; return new Promise((resolve, reject) => { const timer = setTimeout(() => resolve(new Response("", { headers: { "Content-Type": "text/html" } })), 800); options.signal.addEventListener("abort", () => { clearTimeout(timer); reject(new DOMException("Aborted", "AbortError")); }, { once: true }); }); };'
        . 'input.dispatchEvent(new Event("input", { bubbles: true })); await sleep(20); live.stop(); await sleep(150); const pendingCalls = calls; live.start(); root.setAttribute("data-gt-live-debounce", "0");'
        . 'input.dispatchEvent(new Event("input", { bubbles: true })); await sleep(30); const inFlightCalls = calls; live.stop(); const stopAborted = !!(signal && signal.aborted); live.start(); const beforeLate = root.textContent;'
        . 'window.fetch = () => new Promise((resolve) => setTimeout(() => resolve(new Response(\'<section id="audit-live" data-gt-live><p>late</p></section>\', { headers: { "Content-Type": "text/html" } })), 80));'
        . 'input.dispatchEvent(new Event("input", { bubbles: true })); await sleep(30); live.stop(); await sleep(120); const staleIgnored = root.textContent === beforeLate; live.start();'
        . 'window.fetch = (_url, options) => { calls++; signal = options.signal; return new Promise((resolve, reject) => { const timer = setTimeout(() => resolve(new Response("", { headers: { "Content-Type": "text/html" } })), 800); options.signal.addEventListener("abort", () => { clearTimeout(timer); reject(new DOMException("Aborted", "AbortError")); }, { once: true }); }); };'
        . 'input.dispatchEvent(new Event("input", { bubbles: true })); await sleep(30); const detachedSignal = signal; root.remove(); await sleep(30); const disconnectedAborted = !!(detachedSignal && detachedSignal.aborted);'
        . 'live.stop(); live.start(); await sleep(850); window.fetch = nativeFetch; return { pendingCalls, inFlightCalls, stopAborted, staleIgnored, disconnectedAborted };',
    ));
    $record('live lifecycle', $lifecycle);
    $assert(($lifecycle['pendingCalls'] ?? 1) === 0, 'stop cancels pending live debounce', json_encode($lifecycle) ?: '');
    $assert(($lifecycle['inFlightCalls'] ?? 0) === 1 && ($lifecycle['stopAborted'] ?? false) === true, 'stop aborts live requests', json_encode($lifecycle) ?: '');
    $assert(($lifecycle['staleIgnored'] ?? false) === true, 'stop ignores a late live response', json_encode($lifecycle) ?: '');
    $assert(($lifecycle['disconnectedAborted'] ?? false) === true, 'disconnected live roots abort requests', json_encode($lifecycle) ?: '');
    $problemsOf($tools, 'live lifecycle');

    $tools->navigate($baseUrl . '/t/aurora/laboratorio');
    $js('q("[data-testid=lab-exit]").click(); return true;');
    $tools->waitFor('Page.loadEventFired');
    $tools->settle();
    $assert($js('return location.pathname;') === '/', 'frame exit by X-GT-Visit', $text($js('return location.href;')));

    $step = 'section 6';
    // 6. Keyboard: skip link first, visible focus on every tab stop ---------------------------------------
    $tools->navigate($baseUrl . '/t/aurora');
    $tools->press('Tab');
    $first = $asArray($tools->evaluate(Probes::active()));
    $assert(str_contains($text($first['description'] ?? ''), 'Pular'), 'keyboard skip link first', json_encode($first) ?: '');
    $invisible = [];
    for ($i = 0; $i < 40; $i++) {
        $tools->press('Tab');
        $active = $asArray($tools->evaluate(Probes::active()));
        $ring = $asArray($active['ring'] ?? null);
        if (($active['tag'] ?? 'body') !== 'body' && ($ring['visible'] ?? false) !== true) {
            $invisible[] = $text($active['description'] ?? '');
        }
    }
    $record('keyboard', ['first' => $first, 'invisibleFocus' => $invisible]);
    $assert($invisible === [], 'keyboard visible focus', json_encode($invisible) ?: '');

    $step = 'section 7';
    // 7. Reduced motion and forced colours ---------------------------------------------------------------
    $emulate($tools, 1280, 'light', true, [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);
    $tools->navigate($baseUrl . '/t/aurora');
    $motion = $js('q("#panel").setAttribute("data-gt-state", "loading"); return getComputedStyle(q("#panel"), "::before").animationName;');
    $assert($motion === 'none', 'reduced motion', $text($motion));
    $emulate($tools, 1280, 'light', true, [['name' => 'forced-colors', 'value' => 'active']]);
    $tools->navigate($baseUrl . '/t/aurora');
    $tools->press('Tab');
    $tools->press('Tab');
    $forcedFocus = $asArray($tools->evaluate(Probes::active()));
    $forced = $asArray($js('q("#panel").setAttribute("data-gt-state", "loading"); return { forced: matchMedia("(forced-colors: active)").matches, loading: getComputedStyle(q("#panel"), "::before").backgroundColor };'));
    $ringForced = $asArray($forcedFocus['ring'] ?? null);
    $assert(($forced['forced'] ?? false) === true && ($ringForced['style'] ?? 'none') !== 'none', 'forced colours focus', json_encode([$forced, $forcedFocus]) ?: '');
    $screenshot($tools, 'forced-colors-dashboard');
    $problemsOf($tools, 'motion and forced colours');

    $step = 'section 8';
    // 8. Every essential flow without JavaScript ----------------------------------------------------------
    $emulate($tools, 390, 'light', false);
    $tools->navigate($baseUrl . '/t/boreal');
    $assert($tools->evaluate('document.documentElement.classList.contains("gt-live-js")') === false, 'no-js runtime absent');
    $submit = static function (string $expression) use ($tools, &$step): void {
        $step = 'section 8: ' . substr($expression, 0, 80);
        $tools->evaluate($expression);
        $tools->waitFor('Page.loadEventFired');
        $tools->settle();
    };
    $submit('document.querySelector("#counter button[value=increment]").click()');
    $assert($tools->evaluate('document.querySelector("#counter [data-testid=counter-value]").textContent') === '1', 'no-js live action');
    $submit('document.querySelector("#counter button[value=increment]").click()');
    $assert($tools->evaluate('document.querySelector("#counter [data-testid=counter-value]").textContent') === '2', 'no-js live state carried');
    $submit('document.querySelector("#approvals button[value=\'approve?order=501\']").click()');
    $noJsForbidden = $tools->evaluate('document.querySelector("#approvals [data-gt-live-status]").textContent.trim()');
    $assert(str_contains($text($noJsForbidden), 'permissão'), 'no-js forbidden action', $text($noJsForbidden));
    $submit('document.querySelector("#panel a").click()');
    $assert($tools->evaluate('location.search === "?painel=1" && document.querySelector("#panel").textContent.includes("#1")') === true, 'no-js panel link');
    $tools->navigate($baseUrl . '/t/boreal/clientes');
    $submit('(() => { const f = document.querySelector("form[data-fb-form=busca]"); f.querySelector("[name=q]").value = "teste"; f.submit(); })()');
    $assert(str_contains($text($tools->evaluate('document.querySelector("[data-testid=customers-summary]").textContent')), '“teste”'), 'no-js search');
    $tools->navigate($baseUrl . '/t/boreal/clientes');
    $submit('document.querySelector("#customers a[href*=\'pagina=2\']").click()');
    $assert(str_contains($text($tools->evaluate('location.search')), 'pagina=2'), 'no-js pagination');
    $tools->navigate($baseUrl . '/t/boreal/contato');
    $submit('document.querySelector("#contact button[type=submit]").click()');
    $assert($tools->evaluate('document.querySelectorAll("#contact .gt-ui-field-error").length') >= 3, 'no-js form validation');
    $submit('(() => { const s = (n, v) => { document.querySelector("#contact [name=" + n + "]").value = v; }; s("name", "Bruno Exemplo"); s("email", "bruno@example.test"); s("subject", "comercial"); s("message", "Mensagem sem JavaScript, fictícia."); document.querySelector("#contact button[type=submit]").click(); })()');
    $assert($tools->evaluate('location.search === "?enviado=1" && document.querySelector("#contact").textContent.includes("Bruno Exemplo")') === true, 'no-js redirect after POST');
    $screenshot($tools, 'no-js-contact-390');
    // Refused actions and invalid forms answer 403 and 422 by design; the browser logs those loads.
    $problemsOf($tools, 'no-js', '/status of (403|422)/');
    $emulate($tools, 1280, 'light', true);

    $step = 'section 9';
    // 9. Positive control: the harness does detect a CSP violation -----------------------------------------
    $tools->navigate($baseUrl . '/t/aurora');
    $tools->evaluate('(() => { const s = document.createElement("script"); s.textContent = "window.gtInline = 1"; document.head.append(s); return true; })()');
    usleep(200_000);
    $control = array_filter($tools->problems(), static fn (array $problem): bool => $problem['kind'] === 'csp');
    $assert($control !== [] && $tools->evaluate('window.gtInline === undefined') === true, 'csp positive control', 'inline script was not blocked or not reported');
} catch (Throwable $error) {
    $fail('harness', $step . ': ' . get_class($error) . ': ' . $error->getMessage());
} finally {
    $chrome?->close();
    proc_terminate($server);
    proc_close($server);
}

$log = is_file($serverLog) ? (string) file_get_contents($serverLog) : '';
foreach (PhpServerDiagnostics::errorTypes($log) as $type) {
    $fail('php server', 'PHP ' . $type . ' logged by the demo server');
}
$report['failures'] = $failures;
$report['passed'] = $passed;
file_put_contents($output . '/report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
if ($failures !== []) {
    fwrite(STDERR, count($failures) . " browser check(s) failed:\n- " . implode("\n- ", array_slice($failures, 0, 40)) . "\n");
    exit(1);
}
fwrite(STDOUT, 'Browser homologation passed: ' . $passed . ' assertions (' . ($report['browser'] ?? 'unknown browser') . ")\n");
exit(0);
