<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Core;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Ui\Ui;
use GouveaTech\UiLive\Authorization\LiveAuthorizerInterface;
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Exception\InvalidDefinitionException;
use GouveaTech\UiLive\Frame\FrameResponses;
use GouveaTech\UiLive\Http\LiveProcessor;
use GouveaTech\UiLive\Render\LiveMessages;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKeyring;

/**
 * Registers UI Live in a gouveatech/core container: StateCodec, LiveRegistry (with the given components),
 * LiveRenderer, LiveProcessor and FrameResponses as singletons. LiveResponder stays per request, because it
 * needs the request's CsrfProtector (built on the session) and the request's LiveContext.
 */
final class UiLiveServiceProvider implements ServiceProvider
{
    /**
     * @param list<LiveComponentInterface> $components
     * @param ?Ui $ui the application's Ui, so that each component renders in its own id scope (recommended)
     */
    public function __construct(
        private readonly StateKeyring $keys,
        private readonly array $components,
        private readonly ?LiveAuthorizerInterface $authorizer = null,
        private readonly ?LiveMessages $messages = null,
        private readonly int $ttlSeconds = StateCodec::DEFAULT_TTL_SECONDS,
        private readonly ?Ui $ui = null,
    ) {
    }

    public function id(): string
    {
        return 'gouveatech.ui-live';
    }

    /** FrameResponses uses the HTTP provider's ResponseFactory. */
    public function dependencies(): array
    {
        return ['gouveatech.http'];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $keys = $this->keys;
        $components = $this->components;
        $authorizer = $this->authorizer;
        $messages = $this->messages;
        $ttl = $this->ttlSeconds;
        $ui = $this->ui;
        $container->factory(StateCodec::class, static fn (): StateCodec => new StateCodec($keys, null, $ttl), Lifetime::SINGLETON);
        $container->factory(LiveRegistry::class, static fn (): LiveRegistry => new LiveRegistry(...$components), Lifetime::SINGLETON);
        $container->factory(LiveRenderer::class, static fn (Container $c): LiveRenderer => new LiveRenderer(self::service($c, StateCodec::class), $messages, ui: $ui), Lifetime::SINGLETON);
        $container->factory(LiveProcessor::class, static fn (Container $c): LiveProcessor => new LiveProcessor(self::service($c, LiveRegistry::class), self::service($c, StateCodec::class), $authorizer), Lifetime::SINGLETON);
        $container->factory(FrameResponses::class, static fn (Container $c): FrameResponses => new FrameResponses(self::service($c, ResponseFactory::class)), Lifetime::SINGLETON);
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private static function service(Container $container, string $id): object
    {
        $service = $container->get($id);

        return $service instanceof $id ? $service : throw new InvalidDefinitionException(sprintf('Container entry "%s" has an unexpected type.', $id));
    }
}
