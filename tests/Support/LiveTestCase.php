<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\Ui\Ui;
use GouveaTech\UiLive\Authorization\LiveAuthorizerInterface;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Http\LiveProcessor;
use GouveaTech\UiLive\Http\LiveResponder;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKey;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\State\Values;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/** Shared wiring for unit tests: fixed keys and clock, a test component, contexts and requests. */
abstract class LiveTestCase extends TestCase
{
    protected FixedClock $clock;
    protected StateKeyring $keys;
    protected StateCodec $codec;
    protected LiveRegistry $registry;
    protected MemoryCsrfStore $csrfStore;
    protected CsrfProtector $csrf;
    protected Ui $ui;

    protected function setUp(): void
    {
        NoteComponent::$calls = [];
        $this->clock = new FixedClock();
        $this->keys = new StateKeyring(new StateKey('k2', str_repeat('b', 32)), new StateKey('k1', str_repeat('a', 32)));
        $this->codec = new StateCodec($this->keys, $this->clock, 600);
        $this->registry = new LiveRegistry(new NoteComponent());
        $this->csrfStore = new MemoryCsrfStore();
        $this->csrf = new CsrfProtector($this->csrfStore, clock: $this->clock);
        $this->ui = Ui::create();
    }

    /** @param array<string, string|int|bool|null> $attributes */
    protected function context(?string $tenant = 'acme', string $binding = 'session:alice', array $attributes = [], string $application = 'app'): LiveContext
    {
        return new LiveContext($application, $tenant, $binding, $this->csrf->issueToken(), $attributes);
    }

    protected function scope(): RenderScope
    {
        return $this->ui->scope();
    }

    /** @param array<string, mixed> $values */
    protected function state(array $values = []): Values
    {
        return Values::of((new NoteComponent())->schema(), $values);
    }

    /** @param array<string, mixed> $values */
    protected function seal(LiveContext $context, array $values = []): string
    {
        return $this->codec->seal('test.note', $this->state($values), $context);
    }

    protected function processor(?LiveAuthorizerInterface $authorizer = null): LiveProcessor
    {
        return new LiveProcessor($this->registry, $this->codec, $authorizer);
    }

    protected function renderer(): LiveRenderer
    {
        return new LiveRenderer($this->codec, ui: $this->ui);
    }

    /** @param list<string> $trustedOrigins */
    protected function responder(?LiveAuthorizerInterface $authorizer = null, array $trustedOrigins = []): LiveResponder
    {
        $factory = new Psr17Factory();

        return new LiveResponder($this->processor($authorizer), $this->renderer(), new ResponseFactory($factory, $factory), $this->csrf, trustedOrigins: $trustedOrigins);
    }

    /**
     * A live POST as the browser sends it.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    protected function post(array $fields, array $headers = [], string $uri = 'https://app.example/notes'): ServerRequestInterface
    {
        $body = http_build_query($fields, '', '&', PHP_QUERY_RFC1738);
        $request = new ServerRequest('POST', $uri, ['Content-Type' => 'application/x-www-form-urlencoded', 'Sec-Fetch-Site' => 'same-origin'] + $headers, $body);

        return $request->withParsedBody($fields);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, string> the hidden fields of a freshly sealed note in $context
     */
    protected function fields(LiveContext $context, array $values = [], string $action = 'edit'): array
    {
        return [
            '_token' => $context->csrfToken,
            '_gt_live' => 'test.note',
            '_gt_live_id' => 'note',
            '_gt_live_state' => $this->seal($context, $values),
            '_gt_live_action' => $action,
        ];
    }
}
