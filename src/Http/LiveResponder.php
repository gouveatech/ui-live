<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Http;

use Closure;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Http\Csrf\CsrfOptions;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Exception\LiveRequestException;
use GouveaTech\UiLive\Render\LiveRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP entry point of live components, used by the page that renders them (the live form posts to the page).
 *
 * Checks, before anything is interpreted: POST only; application/x-www-form-urlencoded only; body size;
 * same origin (Sec-Fetch-Site and Origin; extra origins only if configured); the CSRF token (header
 * "X-CSRF-Token" or field "_token") through the Security CsrfProtector. Then LiveProcessor applies the
 * submission.
 *
 * With the runtime (header "X-GT-Live: <instance id>") the answer is the re-rendered component region
 * (text/html) or {"error": "<code>"} with the failure status. Without JavaScript the page callback renders the
 * whole page from the LiveOutcome and should answer with its status().
 */
final class LiveResponder
{
    public const HEADER = 'X-GT-Live';
    public const CSRF_HEADER = CsrfOptions::DEFAULT_HEADER;

    /** @var list<string> */
    private readonly array $trustedOrigins;

    /** @param list<string> $trustedOrigins exact extra origins ("https://app.example") allowed besides the request's own */
    public function __construct(
        private readonly LiveProcessor $processor,
        private readonly LiveRenderer $renderer,
        private readonly ResponseFactory $responses,
        private readonly CsrfProtector $csrf,
        private readonly LiveRequestLimits $limits = new LiveRequestLimits(),
        array $trustedOrigins = [],
    ) {
        foreach ($trustedOrigins as $origin) {
            if (preg_match('~\Ahttps?://(?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::[0-9]{1,5})?\z~D', $origin) !== 1) {
                throw new InvalidDefinitionException('Trusted origins must be exact lower-case origins such as "https://app.example".');
            }
        }
        $this->trustedOrigins = $trustedOrigins;
    }

    /** Whether the request is a live form submission (with or without the runtime). */
    public static function isSubmission(ServerRequestInterface $request): bool
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return false;
        }
        if ($request->hasHeader(self::HEADER)) {
            return true;
        }
        $parsed = $request->getParsedBody();

        return is_array($parsed) && array_key_exists(LiveRenderer::FIELD_COMPONENT, $parsed);
    }

    /** Whether the runtime sent the request (and expects a partial answer). */
    public static function isRuntimeRequest(ServerRequestInterface $request): bool
    {
        return LiveRenderer::isValidId($request->getHeaderLine(self::HEADER));
    }

    /**
     * @param Closure(LiveOutcome): ResponseInterface $page renders the full page without JavaScript
     */
    public function respond(ServerRequestInterface $request, LiveContext $context, RenderScope $scope, Closure $page): ResponseInterface
    {
        $runtime = self::isRuntimeRequest($request);
        try {
            $result = $this->process($request, $context);
        } catch (LiveRequestException $refused) {
            if ($runtime) {
                return $this->responses->json(['error' => $refused->failure->value], $refused->failure->status(), ['Cache-Control' => 'no-store']);
            }

            return $page(LiveOutcome::failed($refused->failure));
        }
        if (!$runtime) {
            return $page(LiveOutcome::succeeded($result));
        }
        if ($request->getHeaderLine(self::HEADER) !== $result->id) {
            return $this->responses->json(['error' => LiveFailure::Malformed->value], LiveFailure::Malformed->status(), ['Cache-Control' => 'no-store']);
        }
        $html = $this->renderer->render($result->component, $result->state, $context, $scope, self::target($request), $result->id);

        return $this->responses->html($html->toString(), 200, ['Cache-Control' => 'no-store', 'Vary' => self::HEADER]);
    }

    /**
     * Run every HTTP check and the processor; for applications that build their own response.
     *
     * @throws LiveRequestException
     */
    public function process(ServerRequestInterface $request, LiveContext $context): LiveResult
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            throw new LiveRequestException(LiveFailure::MethodNotAllowed);
        }
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'), 2)[0]));
        if ($type !== 'application/x-www-form-urlencoded') {
            throw new LiveRequestException(LiveFailure::UnsupportedMediaType);
        }
        $length = $request->getHeaderLine('Content-Length');
        if ($length !== '' && (!ctype_digit($length) || (int) $length > $this->limits->maxBodyBytes)) {
            throw new LiveRequestException(LiveFailure::PayloadTooLarge);
        }
        $this->assertSameOrigin($request);
        $submission = LiveSubmission::parse($this->body($request), $this->limits);

        $header = $request->getHeaderLine(self::CSRF_HEADER);
        $candidate = $header !== '' ? $header : $submission->csrfToken;
        if ($candidate === null || $candidate === '' || !$this->csrf->verify($candidate)) {
            throw new LiveRequestException(LiveFailure::Csrf);
        }

        return $this->processor->process($submission, $context);
    }

    /** The URL the live form posted to (the page), reused as the form action of the re-rendered region. */
    public static function target(ServerRequestInterface $request): string
    {
        $uri = $request->getUri();
        $path = $uri->getPath() === '' ? '/' : $uri->getPath();
        $target = $uri->getQuery() === '' ? $path : $path . '?' . $uri->getQuery();
        try {
            LiveRenderer::assertLocalPath($target);
        } catch (InvalidDefinitionException) {
            return '/';
        }

        return $target;
    }

    private function body(ServerRequestInterface $request): string
    {
        $stream = $request->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (!$stream->eof() && strlen($body) <= $this->limits->maxBodyBytes) {
            $chunk = $stream->read(8192);
            if ($chunk === '') {
                break;
            }
            $body .= $chunk;
        }
        if (strlen($body) > $this->limits->maxBodyBytes) {
            throw new LiveRequestException(LiveFailure::PayloadTooLarge);
        }
        if ($body === '') {
            // Some server stacks consume php://input; fall back to the parsed body, refusing nested arrays.
            $parsed = $request->getParsedBody();
            if (is_array($parsed) && $parsed !== []) {
                $pairs = [];
                foreach ($parsed as $name => $value) {
                    if (!is_string($value)) {
                        throw new LiveRequestException(LiveFailure::Malformed);
                    }
                    $pairs[] = urlencode((string) $name) . '=' . urlencode($value);
                }
                $body = implode('&', $pairs);
            }
        }

        return $body;
    }

    /**
     * Same-origin defence in depth (the CSRF token is always required as well):
     * - "Sec-Fetch-Site" is set by the browser and cannot be forged by a page: anything but "same-origin" is
     *   refused, and "same-origin" is accepted;
     * - without it (older browsers), an "Origin" header must equal the request's own origin, when the request
     *   URI carries a trusted authority, or one of the configured trusted origins. Behind the GouveaTech HTTP
     *   SAPI factory the URI has no authority (the Host header is not trusted), so configure the application's
     *   public origin there;
     * - a request with neither header (not a browser) relies on the CSRF token alone.
     */
    private function assertSameOrigin(ServerRequestInterface $request): void
    {
        $site = strtolower($request->getHeaderLine('Sec-Fetch-Site'));
        if ($site !== '') {
            if ($site !== 'same-origin') {
                throw new LiveRequestException(LiveFailure::CrossSite);
            }

            return;
        }
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '' || in_array($origin, $this->trustedOrigins, true)) {
            return;
        }
        $uri = $request->getUri();
        if ($uri->getScheme() === '' || $uri->getHost() === '') {
            throw new LiveRequestException(LiveFailure::CrossSite);
        }
        $own = strtolower($uri->getScheme()) . '://' . strtolower($uri->getHost()) . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
        if ($origin !== $own) {
            throw new LiveRequestException(LiveFailure::CrossSite);
        }
    }
}
