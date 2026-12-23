<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Frame;

use Closure;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Render\LiveRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Responses for pages that host frames. The same URL always works as a full page; when the runtime asks for
 * one frame, the page may answer with just that frame's element (cheaper), or with the full page (the runtime
 * extracts the frame either way). Every answer varies on X-GT-Frame so caches never mix the two.
 */
final class FrameResponses
{
    public const VISIT_HEADER = 'X-GT-Visit';

    public function __construct(private readonly ResponseFactory $responses)
    {
    }

    /**
     * @param Closure(): TrustedHtml $page renders the full document
     * @param array<string, Closure(): TrustedHtml> $frames optional renderers of single frames by id (each must return the element with data-gt-frame="id")
     */
    public function html(ServerRequestInterface $request, Closure $page, array $frames = [], int $status = 200): ResponseInterface
    {
        $frame = FrameRequest::frame($request);
        $render = $frame !== null && isset($frames[$frame]) ? $frames[$frame] : $page;

        return $this->responses->html($render()->toString(), $status, ['Vary' => FrameRequest::HEADER]);
    }

    /**
     * After a successful form submission: 303 to a local URL. The runtime follows it and swaps the frame from
     * the target page (or pushes the URL when the frame advances history); without JavaScript it is plain PRG.
     */
    public function redirect(string $location): ResponseInterface
    {
        LiveRenderer::assertLocalPath($location);

        return $this->responses->redirect($location, 303, ['Vary' => FrameRequest::HEADER]);
    }

    /**
     * Leave the frame: navigate the whole page to a local URL (e.g. the login page). Runtime requests get
     * 204 + "X-GT-Visit: <url>" (the runtime performs a full visit); other requests get a 303.
     */
    public function visit(ServerRequestInterface $request, string $location): ResponseInterface
    {
        LiveRenderer::assertLocalPath($location);
        if (FrameRequest::frame($request) === null) {
            return $this->redirect($location);
        }

        return $this->responses->empty(204, [self::VISIT_HEADER => $location, 'Vary' => FrameRequest::HEADER, 'Cache-Control' => 'no-store']);
    }
}
