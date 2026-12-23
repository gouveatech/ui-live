<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Frame;

use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Frame\FrameRequest;
use GouveaTech\UiLive\Frame\FrameResponses;
use GouveaTech\UiLive\Frame\Frames;
use GouveaTech\UiLive\Render\LiveMessages;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class FramesTest extends TestCase
{
    private function responses(): FrameResponses
    {
        $factory = new Psr17Factory();

        return new FrameResponses(new ResponseFactory($factory, $factory));
    }

    public function testRegionMarkup(): void
    {
        $html = Frames::region('results', TrustedHtml::text('<b>x</b>'), ['history' => 'advance', 'label' => 'Resultados', 'messages' => LiveMessages::forLocale('en-US')])->toString();
        self::assertSame('<div id="results" class="gt-frame" data-gt-frame="results" data-gt-history="advance" role="region" aria-label="Resultados" tabindex="-1" data-gt-loading-label="Loading…" data-gt-error-label="' . LiveMessages::forLocale('en-US')->get('error') . '" data-gt-retry-label="' . LiveMessages::forLocale('en-US')->get('retry') . '">&lt;b&gt;x&lt;/b&gt;</div>', $html);
        $section = Frames::region('panel', TrustedHtml::empty(), ['tag' => 'section', 'label' => 'Painel'])->toString();
        self::assertStringStartsWith('<section id="panel" class="gt-frame" data-gt-frame="panel" aria-label="Painel"', $section, 'a labelled section is already a region');
        foreach ([static fn () => Frames::region('1x', TrustedHtml::empty()), static fn () => Frames::region('a b', TrustedHtml::empty()), static fn () => Frames::region('ok', TrustedHtml::empty(), ['tag' => 'script'])] as $bad) {
            try {
                $bad();
                self::fail('An invalid frame was accepted.');
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testFrameRequestsGetOnlyTheirFrame(): void
    {
        $page = static fn (): TrustedHtml => TrustedHtml::fromTrustedSource('<html>page</html>');
        $frames = ['results' => static fn (): TrustedHtml => TrustedHtml::fromTrustedSource('<div data-gt-frame="results">r</div>')];
        $plain = $this->responses()->html(new ServerRequest('GET', '/'), $page, $frames);
        self::assertSame('<html>page</html>', (string) $plain->getBody());
        self::assertSame(FrameRequest::HEADER, $plain->getHeaderLine('Vary'));
        $frame = $this->responses()->html(new ServerRequest('GET', '/', [FrameRequest::HEADER => 'results']), $page, $frames, 422);
        self::assertSame('<div data-gt-frame="results">r</div>', (string) $frame->getBody());
        self::assertSame(422, $frame->getStatusCode());
        $unknown = $this->responses()->html(new ServerRequest('GET', '/', [FrameRequest::HEADER => 'other']), $page, $frames);
        self::assertSame('<html>page</html>', (string) $unknown->getBody(), 'unknown frames get the page; the runtime extracts or navigates');
        self::assertNull(FrameRequest::frame(new ServerRequest('GET', '/', [FrameRequest::HEADER => '<script>'])));
        self::assertTrue(FrameRequest::targets(new ServerRequest('GET', '/', [FrameRequest::HEADER => 'results']), 'results'));
    }

    public function testRedirectsStayLocal(): void
    {
        $redirect = $this->responses()->redirect('/contato?enviado=1');
        self::assertSame(303, $redirect->getStatusCode());
        self::assertSame('/contato?enviado=1', $redirect->getHeaderLine('Location'));
        $visit = $this->responses()->visit(new ServerRequest('GET', '/', [FrameRequest::HEADER => 'lab']), '/login');
        self::assertSame(204, $visit->getStatusCode());
        self::assertSame('/login', $visit->getHeaderLine(FrameResponses::VISIT_HEADER));
        self::assertSame(303, $this->responses()->visit(new ServerRequest('GET', '/'), '/login')->getStatusCode());
        foreach (['https://evil.example/', '//evil.example', '/\\evil.example', 'javascript:alert(1)'] as $target) {
            try {
                $this->responses()->redirect($target);
                self::fail('Accepted ' . $target);
            } catch (InvalidDefinitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
