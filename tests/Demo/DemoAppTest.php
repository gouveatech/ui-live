<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Demo;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GouveaTech\UiLive\Demo\AssetBuilder;
use GouveaTech\UiLive\Demo\DemoApp;
use GouveaTech\UiLive\Demo\MemoryDemoSession;
use GouveaTech\UiLive\Frame\FrameRequest;
use GouveaTech\UiLive\Http\LiveResponder;
use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\Tests\Support\FixedClock;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** The executable demo, in process: every essential flow without JavaScript, the fragment protocol and the attacks. */
final class DemoAppTest extends TestCase
{
    private static string $work = '';

    private MemoryDemoSession $session;
    private FixedClock $clock;
    private DemoApp $app;

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/gt-ui-live-demo-' . bin2hex(random_bytes(4));
        (new AssetBuilder(self::$work . '/build'))->build(self::$work . '/public');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work === '' || !is_dir(self::$work)) {
            return;
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$work, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $path = $item instanceof \SplFileInfo ? $item->getPathname() : '';
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir(self::$work);
    }

    protected function setUp(): void
    {
        $this->session = new MemoryDemoSession();
        $this->clock = new FixedClock();
        $this->app = $this->app($this->session);
    }

    public function testHomeListsBothTenantsUnderAStrictPolicy(): void
    {
        $response = $this->get('/');
        self::assertSame(200, $response->getStatusCode());
        $csp = $response->getHeaderLine('Content-Security-Policy');
        self::assertMatchesRegularExpression("~script-src 'self' 'nonce-[0-9a-f]{32}'~", $csp);
        self::assertStringContainsString("base-uri 'none'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringNotContainsString('unsafe', $csp);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $html = (string) $response->getBody();
        self::assertStringContainsString('/t/aurora', $html);
        self::assertStringContainsString('/t/boreal', $html);
        self::assertStringContainsString('type="importmap"', $html);
        self::assertSame(0, preg_match('/<script(?![^>]*\bnonce=")(?![^>]*\btype="module"[^>]*\bsrc=)[^>]*>/', $html), 'every script is nonced or an external module');
        self::assertSame(0, preg_match('/\son[a-z]+=/i', $html), 'no inline handlers');
        self::assertSame(0, preg_match('/\sstyle=/i', $html), 'no inline styles');
    }

    public function testUnknownTenantIsNotFound(): void
    {
        self::assertSame(404, $this->get('/t/outra')->getStatusCode());
        self::assertSame(404, $this->get('/t/outra/clientes')->getStatusCode());
        self::assertSame(404, $this->get('/inexistente')->getStatusCode());
    }

    public function testCounterWithoutJavaScriptRendersTheWholePage(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['step'] = '5';
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/aurora', $fields);
        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringContainsString('<html', $html);
        self::assertSame('5', $this->counterValue($html));
    }

    public function testCounterFragmentForTheRuntime(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter']);
        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringNotContainsString('<html', $html);
        self::assertStringStartsWith('<div id="counter"', $html);
        self::assertSame('1', $this->counterValue($html));
    }

    public function testTamperedStateIsRejected(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_state'] = substr($fields['_gt_live_state'], 0, -2) . (str_ends_with($fields['_gt_live_state'], 'AA') ? 'BB' : 'AA');
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter']);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('state_invalid', $this->error($response));
    }

    public function testExpiredStateIsRejected(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_action'] = 'increment';
        $this->clock->advance(1801);
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter']);
        self::assertSame(409, $response->getStatusCode());
        self::assertSame('state_expired', $this->error($response));
    }

    public function testStateOfOneTenantIsRefusedByTheOther(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/boreal', $fields, [LiveResponder::HEADER => 'counter']);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('context_mismatch', $this->error($response));
    }

    public function testStateOfAnotherSessionIsRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_action'] = 'increment';
        $other = new MemoryDemoSession('session:another-visitor');
        $app = $this->app($other);
        $otherFields = $this->liveFields('aurora', 'counter', $app);
        $fields['_token'] = $otherFields['_token'];
        $response = $app->handle($this->request('POST', '/t/aurora', $fields, [LiveResponder::HEADER => 'counter']));
        // The session binding is part of the MAC but never of the token, so another session sees a bad signature.
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('state_invalid', $this->error($response));
    }

    public function testInvalidCsrfTokenIsRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_token'] = str_repeat('a', 43);
        $fields['_gt_live_action'] = 'increment';
        self::assertSame(403, $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter'])->getStatusCode());
        unset($fields['_token']);
        self::assertSame(403, $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter'])->getStatusCode());
    }

    public function testCrossSiteRequestIsRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter', 'Sec-Fetch-Site' => 'cross-site']);
        self::assertSame(403, $response->getStatusCode());
    }

    public function testMassAssignmentOfServerOnlyStateIsRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['count'] = '9999';
        $fields['_gt_live_action'] = 'increment';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter']);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('mass_assignment', $this->error($response));
    }

    public function testMalformedPayloadsAreRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        foreach ([
            ['_gt_live_action' => '__construct'],
            ['_gt_live_action' => 'render'],
            ['_gt_live_action' => 'increment', '_gt_extra' => '1'],
            ['_gt_live_state' => 'not-a-token'],
        ] as $override) {
            $response = $this->post('/t/aurora', $override + $fields, [LiveResponder::HEADER => 'counter']);
            self::assertSame(400, $response->getStatusCode(), (string) json_encode($override));
        }
        self::assertSame(404, $this->post('/t/aurora', ['_gt_live' => 'demo.unknown'] + $fields, [LiveResponder::HEADER => 'counter'])->getStatusCode());
        $raw = $this->request('POST', '/t/aurora', [], [LiveResponder::HEADER => 'counter'], http_build_query($fields) . '&step[]=5');
        self::assertSame(400, $this->app->handle($raw)->getStatusCode());
        $large = $this->request('POST', '/t/aurora', [], [LiveResponder::HEADER => 'counter'], http_build_query($fields) . '&step=' . str_repeat('1', 70_000));
        self::assertContains($this->app->handle($large)->getStatusCode(), [400, 413]);
    }

    public function testInvalidWritableValueIsRefused(): void
    {
        $fields = $this->liveFields('aurora', 'counter');
        $fields['step'] = '1000';
        $fields['_gt_live_action'] = 'increment';
        self::assertSame(422, $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'counter'])->getStatusCode());
    }

    public function testApprovalNeedsTheManagerRoleAndTheTenantsOwnOrder(): void
    {
        $fields = $this->liveFields('aurora', 'approvals');
        $fields['_gt_live_action'] = 'approve?order=101';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'approvals']);
        self::assertSame(403, $response->getStatusCode(), 'the viewer may not approve');

        $this->changeRole('aurora', 'manager');
        $fields = $this->liveFields('aurora', 'approvals');
        $fields['_gt_live_action'] = 'approve?order=101';
        $response = $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'approvals']);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Aprovado', (string) $response->getBody());

        $fields = $this->liveFields('aurora', 'approvals');
        $fields['_gt_live_action'] = 'approve?order=501';
        self::assertSame(422, $this->post('/t/aurora', $fields, [LiveResponder::HEADER => 'approvals'])->getStatusCode(), 'an order of the other tenant');
    }

    public function testForbiddenActionWithoutJavaScriptShowsTheFailure(): void
    {
        $fields = $this->liveFields('aurora', 'approvals');
        $fields['_gt_live_action'] = 'approve?order=101';
        $response = $this->post('/t/aurora', $fields);
        self::assertSame(403, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringContainsString('<html', $html);
        self::assertStringContainsString('Você não tem permissão para esta ação.', $html);
        self::assertStringContainsString('<span class="gt-visually-hidden">Erro: </span>', $html);
        self::assertStringNotContainsString('Error:', $html, 'screen readers hear the page language');
    }

    public function testSearchAndPaginationWithoutJavaScript(): void
    {
        $page = (string) $this->get('/t/aurora/clientes')->getBody();
        self::assertStringContainsString('data-gt-frame="customers"', $page);
        self::assertStringContainsString('pagina=2', $page);
        $second = (string) $this->get('/t/aurora/clientes?pagina=2')->getBody();
        self::assertNotSame($this->tableRows($page), $this->tableRows($second));
        $filtered = (string) $this->get('/t/aurora/clientes?q=' . rawurlencode('Ana'))->getBody();
        foreach ($this->tableRows($filtered) as $row) {
            self::assertStringContainsString('Ana', $row);
        }
        $boreal = (string) $this->get('/t/boreal/clientes')->getBody();
        self::assertStringContainsString('Porto Boreal', $boreal);
        self::assertStringNotContainsString('Vila Aurora', $boreal);
    }

    public function testFrameRequestReturnsOnlyTheRegion(): void
    {
        $response = $this->get('/t/aurora/clientes?pagina=2', [FrameRequest::HEADER => 'customers']);
        self::assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        self::assertStringNotContainsString('<html', $html);
        self::assertStringStartsWith('<div', $html);
        self::assertStringContainsString('data-gt-frame="customers"', $html);
        self::assertStringContainsString('Vary', implode(',', array_keys($response->getHeaders())));
        $unknown = $this->get('/t/aurora/clientes', [FrameRequest::HEADER => 'outro']);
        self::assertStringContainsString('<html', (string) $unknown->getBody(), 'an unknown frame gets the whole page');
    }

    public function testSearchTermIsEscaped(): void
    {
        $html = (string) $this->get('/t/aurora/clientes?q=' . rawurlencode('<script>alert(1)</script>"'))->getBody();
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testContactFormValidatesAndRedirects(): void
    {
        $fields = $this->formFields('/t/aurora/contato', 'contato');
        $invalid = $this->post('/t/aurora/contato', ['name' => 'A', 'email' => 'x', 'subject' => 'suporte', 'message' => 'curta'] + $fields);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertStringContainsString('aria-invalid="true"', (string) $invalid->getBody());

        $frame = $this->post('/t/aurora/contato', ['name' => 'A'] + $fields, [FrameRequest::HEADER => 'contact']);
        self::assertSame(422, $frame->getStatusCode());
        self::assertStringNotContainsString('<html', (string) $frame->getBody());

        $valid = $this->post('/t/aurora/contato', ['name' => 'Pessoa Fictícia', 'email' => 'pessoa@example.test', 'subject' => 'suporte', 'message' => 'Mensagem sintética de teste.'] + $fields);
        self::assertSame(303, $valid->getStatusCode());
        self::assertSame('/t/aurora/contato?enviado=1', $valid->getHeaderLine('Location'));
        self::assertStringContainsString('Pessoa Fictícia', (string) $this->get('/t/aurora/contato?enviado=1')->getBody());

        $forged = $this->post('/t/aurora/contato', ['name' => 'Pessoa Fictícia', 'email' => 'pessoa@example.test', 'subject' => 'suporte', 'message' => 'Mensagem sintética de teste.', '_token' => str_repeat('b', 43)] + $fields);
        self::assertNotSame(303, $forged->getStatusCode(), 'a forged CSRF token never submits');
    }

    public function testThemeAndRoleForms(): void
    {
        $fields = $this->formFields('/', 'tema');
        $response = $this->post('/tema', ['theme' => 'dark', 'return' => '/t/aurora'] + $fields);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/t/aurora', $response->getHeaderLine('Location'));
        self::assertStringContainsString('data-gt-theme="dark"', (string) $this->get('/t/aurora')->getBody());

        $escape = $this->post('/tema', ['theme' => 'light', 'return' => 'https://evil.example/'] + $this->formFields('/', 'tema'));
        self::assertSame(303, $escape->getStatusCode());
        self::assertStringStartsWith('/', $escape->getHeaderLine('Location'));
        self::assertStringNotContainsString('evil', $escape->getHeaderLine('Location'));

        $this->changeRole('boreal', 'manager');
        self::assertStringContainsString('Papel: Gestão', (string) $this->get('/t/boreal')->getBody());
    }

    public function testLaboratoryRoutesExistOnlyInLaboratoryMode(): void
    {
        self::assertSame(404, $this->get('/t/aurora/laboratorio')->getStatusCode());
        $lab = $this->app($this->session, true);
        $page = $lab->handle($this->request('GET', '/t/aurora/laboratorio'));
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('id="lab-counter"', (string) $page->getBody(), 'the MVC integration renders a live component');
        $exit = $lab->handle($this->request('GET', '/t/aurora/laboratorio/sair', [], [FrameRequest::HEADER => 'lab']));
        self::assertSame('/', $exit->getHeaderLine('X-GT-Visit'));
    }

    private function app(MemoryDemoSession $session, bool $lab = false): DemoApp
    {
        return new DemoApp($session, new StateKeyring(new StateKey('demo', str_repeat("\x2a", 32))), self::$work . '/public', $lab, $this->clock);
    }

    /** @param array<string, string> $headers */
    private function get(string $uri, array $headers = []): ResponseInterface
    {
        return $this->app->handle($this->request('GET', $uri, [], $headers));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function post(string $uri, array $fields, array $headers = []): ResponseInterface
    {
        return $this->app->handle($this->request('POST', $uri, $fields, $headers));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    private function request(string $method, string $uri, array $fields = [], array $headers = [], ?string $body = null): ServerRequest
    {
        $query = [];
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $body ??= $method === 'POST' ? http_build_query($fields, '', '&', PHP_QUERY_RFC1738) : '';
        $headers += ['Sec-Fetch-Site' => 'same-origin'];
        if ($method === 'POST') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        }
        $parsed = [];
        parse_str($body, $parsed);

        return (new ServerRequest($method, $uri, $headers, $body))->withQueryParams($query)->withParsedBody($method === 'POST' ? $parsed : null);
    }

    /** @return array<string, string> the hidden fields of a live component on the tenant dashboard */
    private function liveFields(string $tenant, string $id, ?DemoApp $app = null): array
    {
        $html = (string) ($app ?? $this->app)->handle($this->request('GET', '/t/' . $tenant))->getBody();

        return $this->hidden($html, '//*[@id="' . $id . '"]');
    }

    /** @return array<string, string> the hidden fields of the form posted to $action */
    private function formFields(string $page, string $action): array
    {
        $html = (string) $this->get($page === '/' ? '/t/aurora' : $page)->getBody();
        if ($action === 'tema') {
            return $this->hidden($html, '//form[contains(@action, "/tema")]', ['return']);
        }

        return $this->hidden($html, '//form[contains(@action, "/' . $action . '")]');
    }

    /**
     * @param list<string> $skip
     *
     * @return array<string, string>
     */
    private function hidden(string $html, string $container, array $skip = []): array
    {
        $xpath = $this->xpath($html);
        $fields = [];
        $nodes = $xpath->query($container . '//input[@type="hidden"]');
        self::assertNotFalse($nodes);
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement && !in_array($node->getAttribute('name'), $skip, true)) {
                $fields[$node->getAttribute('name')] = $node->getAttribute('value');
            }
        }
        self::assertNotSame([], $fields, 'hidden fields in ' . $container);

        return $fields;
    }

    private function error(ResponseInterface $response): string
    {
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) && is_string($data['error'] ?? null) ? $data['error'] : '';
    }

    private function changeRole(string $tenant, string $role): void
    {
        $fields = $this->hidden((string) $this->get('/t/' . $tenant)->getBody(), '//form[contains(@action, "/papel")]');
        $response = $this->post('/t/' . $tenant . '/papel', ['role' => $role] + $fields);
        self::assertSame(303, $response->getStatusCode());
    }

    private function counterValue(string $html): string
    {
        $nodes = $this->xpath($html)->query('//*[@data-testid="counter-value"]');
        self::assertNotFalse($nodes);
        $node = $nodes->item(0);
        self::assertInstanceOf(DOMElement::class, $node);

        return trim($node->textContent);
    }

    /** @return list<string> */
    private function tableRows(string $html): array
    {
        $rows = [];
        $nodes = $this->xpath($html)->query('//*[@data-gt-frame="customers"]//tbody/tr');
        self::assertNotFalse($nodes);
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $rows[] = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
            }
        }

        return $rows;
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }
}
