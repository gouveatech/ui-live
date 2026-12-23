<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Runtime;

use GouveaTech\UiLive\Tests\Support\ModuleAudit;
use GouveaTech\UiLive\UiLiveResources;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuntimeSourceTest extends TestCase
{
    public function testRuntimeIsAValidModuleWithoutForbiddenApis(): void
    {
        $source = (string) file_get_contents(UiLiveResources::runtimePath());
        $audit = ModuleAudit::audit($source);
        self::assertSame([], $audit['problems']);
        self::assertSame([], $audit['imports'], 'the runtime has no dependencies');
        self::assertSame(['Controller', 'cancel', 'morph', 'register', 'sanitize', 'start', 'stop', 'version', 'visit'], $audit['exports']);
        self::assertStringContainsString("const VERSION = '" . UiLiveResources::VERSION . "';", $source);
    }

    public function testDemoModuleImportsOnlyTheRuntime(): void
    {
        $audit = ModuleAudit::audit((string) file_get_contents(dirname(__DIR__, 3) . '/examples/demo/assets/demo.mjs'));
        self::assertSame([], $audit['problems']);
        self::assertSame(['gouveatech-ui-live/ui-live.mjs'], $audit['imports']);
    }

    /** @return iterable<string, array{string, non-empty-string}> */
    public static function hostileSources(): iterable
    {
        yield 'eval' => ['window.eval(code);', 'forbidden: eval()'];
        yield 'function constructor' => ['const f = new Function("return 1");', 'forbidden: the Function constructor'];
        yield 'innerHTML' => ['el.innerHTML = html;', 'forbidden: innerHTML'];
        yield 'outerHTML' => ['el.outerHTML = html;', 'forbidden: outerHTML'];
        yield 'adjacent' => ['el.insertAdjacentHTML("beforeend", html);', 'forbidden: insertAdjacentHTML'];
        yield 'document.write' => ['document.write(html);', 'forbidden: document.write'];
        yield 'dynamic import' => ['import(url).then(run);', 'forbidden: dynamic import()'];
        yield 'string timer' => ['setTimeout("run()", 10);', 'forbidden: setTimeout with a string'];
        yield 'syntax' => ['function broken( {', 'syntax'];
    }

    /** @param non-empty-string $problem */
    #[DataProvider('hostileSources')]
    public function testAuditCatchesForbiddenCode(string $source, string $problem): void
    {
        $problems = ModuleAudit::audit($source)['problems'];
        self::assertNotSame([], $problems);
        self::assertStringStartsWith($problem, $problems[0]);
    }

    public function testCommentsAndStringsAreNotCode(): void
    {
        $audit = ModuleAudit::audit("// eval and innerHTML are banned\nconst note = 'no innerHTML, no eval';\nexport const ok = note;");
        self::assertSame([], $audit['problems']);
        self::assertSame(['ok'], $audit['exports']);
    }
}
