<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Unit\Integration;

use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetType;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Authorization\Role\RoleName;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Multitenant\Tenant;
use GouveaTech\Multitenant\TenantContext;
use GouveaTech\Multitenant\TenantId;
use GouveaTech\Session\Clock\SystemClock;
use GouveaTech\Session\Config\SessionConfiguration;
use GouveaTech\Session\SessionManager;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Frame\FrameResponses;
use GouveaTech\UiLive\Http\LiveProcessor;
use GouveaTech\UiLive\Integration\Assets\UiLiveAssets;
use GouveaTech\UiLive\Integration\Authorization\AuthorizationManagerAuthorizer;
use GouveaTech\UiLive\Integration\Core\UiLiveServiceProvider;
use GouveaTech\UiLive\Integration\Multitenant\TenantBinding;
use GouveaTech\UiLive\Integration\Session\SessionBinding;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\State\Values;
use GouveaTech\UiLive\Tests\Support\LiveTestCase;
use GouveaTech\UiLive\Tests\Support\MemorySessionStore;
use GouveaTech\UiLive\Tests\Support\NoteComponent;
use GouveaTech\UiLive\UiLiveResources;
use Nyholm\Psr7\Factory\Psr17Factory;

final class IntegrationsTest extends LiveTestCase
{
    public function testAssetsCatalogCompilesTheRuntimeAndStylesheet(): void
    {
        $definitions = UiLiveAssets::definitions('vendor-live');
        self::assertSame(['vendor-live/ui-live.css', 'vendor-live/ui-live.mjs'], array_map(static fn ($d) => $d->name, $definitions));
        self::assertSame(AssetType::JavaScript, $definitions[1]->type);
        $build = (new AssetCompiler(UiLiveAssets::sourceRoot()))->compile(UiLiveAssets::catalog());
        self::assertCount(2, $build->all());
        self::assertFileExists(UiLiveResources::runtimePath());
        self::assertFileExists(UiLiveResources::stylesheetPath());
        self::assertStringContainsString("const VERSION = '" . UiLiveResources::VERSION . "'", (string) file_get_contents(UiLiveResources::runtimePath()));
    }

    public function testServiceProviderRegistersSingletons(): void
    {
        $container = new Container();
        $factory = new Psr17Factory();
        $container->factory(ResponseFactory::class, static fn (): ResponseFactory => new ResponseFactory($factory, $factory));
        $provider = new UiLiveServiceProvider($this->keys, [new NoteComponent()], ui: $this->ui);
        $provider->register($container, new ConfigRepository([]));
        self::assertSame('gouveatech.ui-live', $provider->id());
        self::assertSame(['gouveatech.http'], $provider->dependencies());
        foreach ([StateCodec::class, LiveRegistry::class, LiveRenderer::class, LiveProcessor::class, FrameResponses::class] as $id) {
            self::assertSame($container->get($id), $container->get($id), $id);
        }
        $registry = $container->get(LiveRegistry::class);
        self::assertInstanceOf(LiveRegistry::class, $registry);
        self::assertTrue($registry->has('test.note'));
    }

    public function testMvcComponentRendersThroughTheRegistry(): void
    {
        $views = sys_get_temp_dir() . '/gt-ui-live-mvc-' . bin2hex(random_bytes(4));
        mkdir($views);
        file_put_contents($views . '/page.php', '<?php echo $context->component("live", ["component" => "test.note", "props" => ["title" => "Via MVC"], "id" => "mvc-note"]);');
        try {
            $live = new \GouveaTech\UiLive\Integration\Mvc\LiveMvcComponent($this->registry, $this->renderer(), $this->context(), $this->scope(), '/notes');
            $renderer = new \GouveaTech\Mvc\View\ViewRenderer(new \GouveaTech\Mvc\View\ViewPathResolver([$views]), new \GouveaTech\Mvc\View\ComponentRegistry(['live' => $live]), new \GouveaTech\Mvc\View\HtmlEscaper(), new \GouveaTech\Mvc\View\RenderCoordinator());
            $html = $renderer->render('page');
            self::assertStringStartsWith('<div id="mvc-note" class="gt-live"', $html);
            self::assertStringContainsString('Via MVC', $html);
        } finally {
            unlink($views . '/page.php');
            rmdir($views);
        }
    }

    public function testAuthorizationManagerDecidesProtectedActions(): void
    {
        $roles = new class () implements RoleAssignmentProviderInterface {
            public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
            {
                return $principal->identifier === 'alice' ? [new RoleName('editor')] : [];
            }
        };
        $permissions = new class () implements PermissionAssignmentProviderInterface {
            public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
            {
                return [];
            }

            public function roleVotesFor(RoleName $role, AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
            {
                return $role->value === 'editor' && $permission->value === 'notes.transfer' ? [AuthorizationVote::GRANT] : [];
            }
        };
        $manager = new AuthorizationManager($roles, $permissions, AuthorizationTenantMode::SINGLE_TENANT);
        $authorizer = new AuthorizationManagerAuthorizer($manager, static function (LiveContext $context, string $ability): ?AuthorizationRequest {
            $user = $context->attribute('user');
            if (!is_string($user)) {
                return null;
            }

            return new AuthorizationRequest(new AuthorizationPrincipal('user', $user, 'app', '1'), new PermissionName($ability), new AuthorizationContext());
        });
        $state = Values::defaults((new NoteComponent())->schema());
        self::assertTrue($authorizer->allows($this->context(attributes: ['user' => 'alice']), 'notes.transfer', 'test.note', $state));
        self::assertFalse($authorizer->allows($this->context(attributes: ['user' => 'bob']), 'notes.transfer', 'test.note', $state));
        self::assertFalse($authorizer->allows($this->context(attributes: ['user' => 'alice']), 'notes.delete', 'test.note', $state));
        self::assertFalse($authorizer->allows($this->context(), 'notes.transfer', 'test.note', $state), 'no principal denies');
    }

    public function testTenantAndSessionBindings(): void
    {
        self::assertNull(TenantBinding::of(null));
        self::assertSame(TenantId::fromText('acme')->canonicalValue(), TenantBinding::of(new TenantContext(new Tenant(TenantId::fromText('acme')))));
        self::assertNotSame(TenantBinding::of(new TenantContext(new Tenant(TenantId::fromText('acme')))), TenantBinding::of(new TenantContext(new Tenant(TenantId::fromInteger(1)))));

        $session = new SessionManager(new MemorySessionStore(), new SessionConfiguration(), new SystemClock());
        $binding = SessionBinding::of($session);
        self::assertSame('session:' . $session->id(), $binding);
        $context = new LiveContext('app', 'acme', $binding, 't');
        $token = $this->codec->seal('test.note', $this->state(), $context);
        $session->regenerate();
        $after = new LiveContext('app', 'acme', SessionBinding::of($session), 't');
        self::assertNotSame($binding, $after->binding());
        $this->expectException(\GouveaTech\UiLive\Security\StateRejectedException::class);
        $this->codec->open($token, 'test.note', (new NoteComponent())->schema(), $after);
    }
}
