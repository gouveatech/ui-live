<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Http;

use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Http\LiveOutcome;
use GouveaTech\UiLive\Http\LiveResponder;
use GouveaTech\UiLive\Tests\Support\LiveTestCase;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class LiveResponderTest extends LiveTestCase
{
    private ?LiveOutcome $outcome = null;

    /** @param list<string> $trusted */
    private function respond(ServerRequestInterface $request, ?\GouveaTech\UiLive\Context\LiveContext $context = null, array $trusted = []): ResponseInterface
    {
        $this->outcome = null;
        $factory = new Psr17Factory();
        $responses = new ResponseFactory($factory, $factory);

        return $this->responder(trustedOrigins: $trusted)->respond($request, $context ?? $this->context(), $this->scope(), function (LiveOutcome $outcome) use ($responses): ResponseInterface {
            $this->outcome = $outcome;

            return $responses->html('<p>page</p>', $outcome->status());
        });
    }

    /** @return array<string, string> */
    private function runtime(string $id = 'note'): array
    {
        return ['X-GT-Live' => $id];
    }

    private static function error(ResponseInterface $response): string
    {
        $data = json_decode((string) $response->getBody(), true);

        return is_array($data) && is_string($data['error'] ?? null) ? $data['error'] : '';
    }

    public function testRuntimeRequestsGetTheComponentFragment(): void
    {
        $context = $this->context();
        $response = $this->respond($this->post($this->fields($context), $this->runtime()), $context);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('X-GT-Live', $response->getHeaderLine('Vary'));
        $html = (string) $response->getBody();
        self::assertStringStartsWith('<div id="note" class="gt-live" data-gt-live="test.note"', $html);
        self::assertStringContainsString('action="/notes"', $html);
        self::assertStringNotContainsString('<html', $html);
        self::assertNull($this->outcome, 'the page is not rendered for the runtime');
    }

    public function testWithoutTheRuntimeThePageGetsTheOutcome(): void
    {
        $context = $this->context();
        $response = $this->respond($this->post($this->fields($context)), $context);
        self::assertSame('<p>page</p>', (string) $response->getBody());
        self::assertSame(1, $this->outcome?->result?->state->int('edits'));
        $refused = $this->respond($this->post(['owner' => '9'] + $this->fields($context)), $context);
        self::assertSame(400, $refused->getStatusCode());
        self::assertSame('mass_assignment', $this->outcome?->failure?->value);
    }

    public function testCsrfIsRequiredFromTheHeaderOrTheField(): void
    {
        $context = $this->context();
        $fields = $this->fields($context);
        $withoutField = $fields;
        unset($withoutField['_token']);
        self::assertSame(200, $this->respond($this->post($withoutField, $this->runtime() + ['X-CSRF-Token' => $context->csrfToken]), $context)->getStatusCode());
        foreach ([$this->post($withoutField, $this->runtime()), $this->post(['_token' => 'forged'] + $fields, $this->runtime()), $this->post($fields, $this->runtime() + ['X-CSRF-Token' => 'forged'])] as $request) {
            $response = $this->respond($request, $context);
            self::assertSame(403, $response->getStatusCode());
            self::assertSame('csrf', self::error($response));
        }
    }

    public function testCrossOriginRequestsAreRefused(): void
    {
        $context = $this->context();
        $fields = $this->fields($context);
        $cross = $this->post($fields, $this->runtime())->withHeader('Sec-Fetch-Site', 'cross-site');
        self::assertSame('cross_site', self::error($this->respond($cross, $context)));
        self::assertSame('cross_site', self::error($this->respond($this->post($fields, $this->runtime())->withHeader('Sec-Fetch-Site', 'same-site'), $context)));
        $legacy = $this->post($fields, $this->runtime())->withoutHeader('Sec-Fetch-Site');
        self::assertSame(200, $this->respond($legacy->withHeader('Origin', 'https://app.example'), $context)->getStatusCode(), 'own origin');
        self::assertSame('cross_site', self::error($this->respond($legacy->withHeader('Origin', 'https://evil.example'), $context)));
        self::assertSame('cross_site', self::error($this->respond($legacy->withHeader('Origin', 'null'), $context)));
        self::assertSame(200, $this->respond($legacy, $context)->getStatusCode(), 'no browser headers: the CSRF token decides');
        $authorityless = $legacy->withUri($legacy->getUri()->withScheme('')->withHost(''))->withHeader('Origin', 'https://app.example');
        self::assertSame('cross_site', self::error($this->respond($authorityless, $context)), 'unknown own origin');
        self::assertSame(200, $this->respond($authorityless, $context, ['https://app.example'])->getStatusCode(), 'configured origin');
        $loopback = $authorityless->withHeader('Origin', 'http://[::1]:8080');
        self::assertSame(200, $this->respond($loopback, $context, ['http://[::1]:8080'])->getStatusCode(), 'configured IPv6 origin');
        self::assertSame('cross_site', self::error($this->respond($loopback, $context, ['https://app.example'])), 'IPv6 origin not configured');
        $this->expectException(InvalidDefinitionException::class);
        $this->responder(trustedOrigins: ['https://app.example/path']);
    }

    public function testTransportChecks(): void
    {
        $context = $this->context();
        $fields = $this->fields($context);
        $get = new ServerRequest('GET', 'https://app.example/notes', $this->runtime());
        self::assertSame(405, $this->respond($get, $context)->getStatusCode());
        $json = $this->post($fields, $this->runtime())->withHeader('Content-Type', 'application/json');
        self::assertSame(415, $this->respond($json, $context)->getStatusCode());
        $big = $this->post($fields, $this->runtime())->withHeader('Content-Length', '999999');
        self::assertSame(413, $this->respond($big, $context)->getStatusCode());
        $wrongId = $this->post($fields, $this->runtime('other'));
        self::assertSame('malformed', self::error($this->respond($wrongId, $context)), 'the header names the region being replaced');
        self::assertSame(400, $this->respond($this->post(['title[]' => 'x'] + $fields, $this->runtime()), $context)->getStatusCode());
    }

    public function testRefusalsReachTheRuntimeAsJsonCodes(): void
    {
        $context = $this->context();
        $fields = $this->fields($context);
        $cases = [
            'state_invalid' => ['_gt_live_state' => 'v1.k2.e30.' . str_repeat('A', 43)] + $fields,
            'unknown_action' => ['_gt_live_action' => 'dangerous'] + $fields,
            'forbidden' => ['_gt_live_action' => 'transfer?to=2'] + $fields,
            'invalid_input' => ['color' => 'red'] + $fields,
            'unknown_component' => ['_gt_live' => 'test.other'] + $fields,
        ];
        foreach ($cases as $code => $body) {
            $response = $this->respond($this->post($body, $this->runtime()), $context);
            self::assertSame($code, self::error($response), $code);
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        }
        self::assertSame('context_mismatch', self::error($this->respond($this->post($fields, $this->runtime()), $this->context('globex'))));
        $this->clock->advance(3600);
        self::assertSame(409, $this->respond($this->post($fields, $this->runtime()), $context)->getStatusCode());
    }

    public function testRequestClassification(): void
    {
        $context = $this->context();
        self::assertTrue(LiveResponder::isSubmission($this->post($this->fields($context))));
        self::assertTrue(LiveResponder::isRuntimeRequest($this->post($this->fields($context), $this->runtime())));
        self::assertFalse(LiveResponder::isSubmission($this->post(['q' => 'x'])));
        self::assertSame('/notes?page=2', LiveResponder::target($this->post([], [], 'https://app.example/notes?page=2')));
    }
}
