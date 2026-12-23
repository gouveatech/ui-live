<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Render;

use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Http\LiveFailure;
use GouveaTech\UiLive\Render\LiveMessages;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Tests\Support\LiveTestCase;
use GouveaTech\UiLive\Tests\Support\NoteComponent;

final class LiveRendererTest extends LiveTestCase
{
    private ?\GouveaTech\UiLive\Context\LiveContext $shared = null;

    private function html(string $title = 'Nota', ?LiveFailure $failure = null, string $id = 'note', string $action = '/notes'): string
    {
        $this->shared ??= $this->context();

        return $this->renderer()->render(new NoteComponent(), $this->state(['title' => $title]), $this->shared, $this->scope(), $action, $id, $failure)->toString();
    }

    public function testRendersAProgressivelyEnhancedForm(): void
    {
        $html = $this->html();
        self::assertStringStartsWith('<div id="note" class="gt-live" data-gt-live="test.note" data-gt-live-writable="title color pinned"', $html);
        self::assertMatchesRegularExpression('~<form class="gt-live__form" method="post" action="/notes" data-gt-live-form>~', $html);
        foreach (['_token', '_gt_live', '_gt_live_id', '_gt_live_state'] as $field) {
            self::assertStringContainsString('type="hidden" name="' . $field . '"', $html);
        }
        $refresh = strpos($html, 'value="$refresh"');
        $firstAction = strpos($html, 'value="edit"');
        self::assertNotFalse($refresh);
        self::assertNotFalse($firstAction);
        self::assertLessThan($firstAction, $refresh, 'Enter in a field triggers the hidden refresh, never an action');
        self::assertStringContainsString('value="tag?name=urgente"', $html);
        self::assertStringContainsString('role="status" aria-live="polite" data-gt-live-status', $html);
        self::assertStringNotContainsString('<script', $html);
    }

    public function testStateIsEscapedEverywhere(): void
    {
        $payload = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
        $html = $this->html(substr($payload, 0, 80));
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        $dom = new \DOMDocument();
        self::assertTrue(@$dom->loadHTML('<!DOCTYPE html><meta charset="utf-8">' . $html));
        self::assertSame(0, $dom->getElementsByTagName('script')->length);
        self::assertSame(0, $dom->getElementsByTagName('img')->length);
    }

    public function testIdsAreScopedPerComponentAndStableAcrossRenders(): void
    {
        $first = $this->html();
        $second = $this->html();
        preg_match_all('/ id="([^"]+)"/', $first, $ids);
        self::assertSame($first, $second, 'the page and the fragment render the same ids');
        $prefix = LiveRenderer::idPrefix('note');
        self::assertMatchesRegularExpression('/\Alv[0-9a-f]{8}\z/D', $prefix);
        self::assertNotSame($prefix, LiveRenderer::idPrefix('note2'));
        foreach (array_slice($ids[1], 1) as $id) {
            self::assertStringStartsWith($prefix . '-', $id);
        }
        $scope = $this->scope();
        $context = $this->context();
        $renderer = $this->renderer();
        $renderer->render(new NoteComponent(), $this->state(), $context, $scope, '/notes', 'note');
        $this->expectException(\GouveaTech\Ui\Exception\DuplicateIdException::class);
        $renderer->render(new NoteComponent(), $this->state(), $context, $scope, '/notes', 'note');
    }

    public function testFailuresAreRenderedAsAccessibleAlerts(): void
    {
        $html = $this->html(failure: LiveFailure::StateExpired);
        self::assertStringContainsString(LiveMessages::forLocale('pt-BR')->forFailure(LiveFailure::StateExpired), $html);
        self::assertStringContainsString('gt-ui-alert', $html);
        self::assertStringContainsString('<span class="gt-visually-hidden">Erro: </span>', $html, 'the hidden prefix is in the page language');
        self::assertStringNotContainsString('Error:', $html);
        $invalid = $this->html(failure: LiveFailure::InvalidInput);
        self::assertStringContainsString('gt-alert--warning', $invalid);
        self::assertStringContainsString('<span class="gt-visually-hidden">Atenção: </span>', $invalid);
    }

    public function testActionsAndTargetsAreValidated(): void
    {
        foreach (['https://evil.example/', '//evil.example/x', 'javascript:alert(1)', '/a b', "/a\nb", '\\\\host'] as $action) {
            try {
                $this->html(action: $action);
                self::fail('Accepted action ' . $action);
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidDefinitionException::class);
        $this->html(id: '1bad');
    }

    public function testCsrfTokenIsRequired(): void
    {
        $this->expectException(InvalidDefinitionException::class);
        $this->renderer()->render(new NoteComponent(), $this->state(), $this->context()->withCsrfToken(''), $this->scope(), '/notes', 'note');
    }

    public function testMountUsesServerProps(): void
    {
        $html = $this->renderer()->mount(new NoteComponent(), $this->context(), $this->scope(), '/notes', ['title' => 'Montada'], 'note')->toString();
        self::assertStringContainsString('<p class="note-title">Montada</p>', $html);
        self::assertSame('live-test-note', LiveRenderer::defaultId('test.note'));
    }

    public function testMessagesExistInBothLocales(): void
    {
        foreach (['pt-BR', 'en-US'] as $locale) {
            $messages = LiveMessages::forLocale($locale);
            foreach (['loading', 'error', 'retry', 'expired', 'forbidden', 'invalid', 'update'] as $key) {
                self::assertNotSame('', $messages->get($key), $locale . ' ' . $key);
            }
            foreach (LiveFailure::cases() as $failure) {
                self::assertNotSame('', $messages->forFailure($failure));
            }
        }
    }
}
