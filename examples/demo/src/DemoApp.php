<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Assets\AssetManifest;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\HtmlAssetRenderer;
use GouveaTech\FormBuilder\Definition\FormDefinition;
use GouveaTech\FormBuilder\Http\Input;
use GouveaTech\FormBuilder\Render\FormRenderer;
use GouveaTech\FormBuilder\Render\RenderOptions;
use GouveaTech\FormBuilder\Submission\FormProcessor;
use GouveaTech\FormBuilder\Submission\FormState;
use GouveaTech\FormBuilder\Submission\ProcessOptions;
use GouveaTech\FormBuilder\Submission\Rejection;
use GouveaTech\FormBuilder\Submission\SubmissionResult;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\ControllerResolver;
use GouveaTech\Http\Routing\Route;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Mvc\View\ComponentRegistry;
use GouveaTech\Mvc\View\HtmlEscaper;
use GouveaTech\Mvc\View\RenderCoordinator;
use GouveaTech\Mvc\View\ViewPathResolver;
use GouveaTech\Mvc\View\ViewRenderer;
use GouveaTech\Security\Clock\ClockInterface;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Http\SecurityHeaders;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\Ui\Theme\ThemeMode;
use GouveaTech\Ui\Ui;
use GouveaTech\UiLive\Authorization\CallbackAuthorizer;
use GouveaTech\UiLive\Component\LiveRegistry;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Demo\Components\Approvals;
use GouveaTech\UiLive\Demo\Components\Counter;
use GouveaTech\UiLive\Frame\FrameRequest;
use GouveaTech\UiLive\Frame\FrameResponses;
use GouveaTech\UiLive\Frame\Frames;
use GouveaTech\UiLive\Http\LiveOutcome;
use GouveaTech\UiLive\Http\LiveProcessor;
use GouveaTech\UiLive\Http\LiveResponder;
use GouveaTech\UiLive\Integration\Mvc\LiveMvcComponent;
use GouveaTech\UiLive\Render\LiveMessages;
use GouveaTech\UiLive\Render\LiveRenderer;
use GouveaTech\UiLive\Security\StateCodec;
use GouveaTech\UiLive\Security\StateKeyring;
use GouveaTech\UiLive\State\Values;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Executable demonstration of UI Live with synthetic data only: a reactive counter, an action protected by
 * authorization, dynamic search with pagination in a frame, a Form Builder form validated in a frame, a
 * partially refreshed panel and two tenants with their own themes. Every flow also works without JavaScript.
 *
 * Laboratory mode (tests and the browser check only) adds a page with a hostile fragment, a frame exit, a
 * simulated server failure, slow responses and a probe controller; it is off by default.
 */
final class DemoApp
{
    public const APPLICATION = 'ui-live-demo';
    public const ROLES = ['viewer' => 'Leitura', 'manager' => 'Gestão'];
    public const THEMES = ['auto' => 'Automático', 'light' => 'Claro', 'dark' => 'Escuro'];
    public const LIVE_IDS = ['counter' => 'demo.counter', 'approvals' => 'demo.approvals'];

    private readonly Ui $ui;
    private readonly ResponseFactory $responses;
    private readonly FrameResponses $frames;
    private readonly StateCodec $codec;
    private readonly LiveRegistry $registry;
    private readonly LiveRenderer $renderer;
    private readonly LiveMessages $messages;
    private readonly CsrfProtector $csrf;
    private ?string $token = null;
    private ?HtmlAssetRenderer $assets = null;

    public function __construct(
        private readonly DemoSession $session,
        StateKeyring $keys,
        private readonly string $assetsDirectory,
        private readonly bool $lab = false,
        ?ClockInterface $clock = null,
    ) {
        $factory = new Psr17Factory();
        $this->ui = Themes::ui();
        $this->responses = new ResponseFactory($factory, $factory);
        $this->frames = new FrameResponses($this->responses);
        $this->codec = new StateCodec($keys, $clock, 1800);
        $this->registry = new LiveRegistry(new Counter(), new Approvals());
        $this->messages = LiveMessages::forLocale('pt-BR');
        $this->renderer = new LiveRenderer($this->codec, $this->messages, ui: $this->ui);
        $this->csrf = new CsrfProtector($session->csrfStore(), clock: $clock);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->token = null;
        $nonce = bin2hex(random_bytes(16));
        $response = $this->router($nonce)->handle($request);
        foreach (self::securityHeaders($nonce) as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response->hasHeader('Cache-Control') ? $response : $response->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Strict CSP: scripts only from this origin plus the nonced import map; no inline styles or handlers.
     *
     * @return array<string, string>
     */
    public static function securityHeaders(string $nonce): array
    {
        $csp = "default-src 'self'; script-src 'self' 'nonce-" . $nonce . "'; style-src 'self'; img-src 'self' data:; font-src 'self'; "
            . "connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'";

        return SecurityHeaders::strictSameOrigin()->withContentSecurityPolicy($csp)->toArray();
    }

    public function registry(): LiveRegistry
    {
        return $this->registry;
    }

    public function codec(): StateCodec
    {
        return $this->codec;
    }

    /** The live context of the current visitor in a tenant, exactly as the demo builds it for each request. */
    public function liveContext(string $tenant): LiveContext
    {
        return new LiveContext(self::APPLICATION, $tenant, $this->session->binding(), $this->token(), ['role' => $this->role()]);
    }

    private function router(string $nonce): Router
    {
        $router = new Router($this->responses, new ControllerResolver(new NoContainer()));
        $router->get('/', fn (ServerRequestInterface $r): ResponseInterface => $this->page($r, $nonce, null, 'home', 'Demonstração', []));
        $router->post('/tema', fn (ServerRequestInterface $r): ResponseInterface => $this->theme($r, $nonce));
        $router->get('/t/{tenant}', fn (ServerRequestInterface $r): ResponseInterface => $this->dashboard($r, $nonce, null, null))->whereSlug('tenant');
        $router->post('/t/{tenant}', fn (ServerRequestInterface $r): ResponseInterface => $this->live($r, $nonce))->whereSlug('tenant');
        $router->post('/t/{tenant}/papel', fn (ServerRequestInterface $r): ResponseInterface => $this->changeRole($r, $nonce))->whereSlug('tenant');
        $router->get('/t/{tenant}/clientes', fn (ServerRequestInterface $r): ResponseInterface => $this->customers($r, $nonce))->whereSlug('tenant');
        $router->get('/t/{tenant}/contato', fn (ServerRequestInterface $r): ResponseInterface => $this->contact($r, $nonce))->whereSlug('tenant');
        $router->post('/t/{tenant}/contato', fn (ServerRequestInterface $r): ResponseInterface => $this->contact($r, $nonce))->whereSlug('tenant');
        if ($this->lab) {
            $router->get('/t/{tenant}/laboratorio', fn (ServerRequestInterface $r): ResponseInterface => $this->laboratory($r, $nonce))->whereSlug('tenant');
            $router->get('/t/{tenant}/laboratorio/hostil', fn (ServerRequestInterface $r): ResponseInterface => $this->hostile($r, $nonce))->whereSlug('tenant');
            $router->get('/t/{tenant}/laboratorio/sair', fn (ServerRequestInterface $r): ResponseInterface => $this->frames->visit($r, '/'))->whereSlug('tenant');
            $router->get('/t/{tenant}/laboratorio/falha', fn (): ResponseInterface => $this->responses->text('Falha simulada', 500))->whereSlug('tenant');
        }

        return $router;
    }

    /* ------------------------------------------------------------------------------------------ pages */

    private function dashboard(ServerRequestInterface $request, string $nonce, ?LiveOutcome $outcome, ?string $target): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $scope = $this->scope($tenant);
        $context = $this->liveContext($tenant);
        $blocks = [];
        foreach (self::LIVE_IDS as $id => $name) {
            $component = $this->registry->get($name);
            $result = $outcome?->result;
            if ($result !== null && $result->id === $id && $result->component->name() === $name) {
                $blocks[$id] = $this->renderer->render($component, $result->state, $context, $scope, '/t/' . $tenant, $id);
                continue;
            }
            $failure = $outcome?->failure !== null && $target === $id ? $outcome->failure : null;
            $state = Values::of($component->schema(), $component->mount([], $context));
            $blocks[$id] = $this->renderer->render($component, $state, $context, $scope, '/t/' . $tenant, $id, $failure);
        }
        if ($outcome?->failure !== null && $target === null) {
            $blocks['notice'] = $scope->render('alert', ['tone' => 'danger', 'toneLabel' => $this->messages->get('errorLabel'), 'title' => 'A ação não foi aplicada', 'message' => $this->messages->forFailure($outcome->failure), 'live' => 'assertive']);
        }
        $revision = self::intQuery($request, 'painel', 0, 0, 9999);
        $panel = fn (): TrustedHtml => $this->panel($tenant, $revision, $scope);
        $blocks['role'] = $this->forms(Forms::role('/t/' . $tenant . '/papel', $this->role()), $scope, null, true);
        $blocks['roleBadge'] = $scope->render('badge', ['label' => 'Papel: ' . self::ROLES[$this->role()], 'tone' => $this->role() === 'manager' ? 'info' : 'neutral']);

        return $this->frames->html(
            $request,
            fn (): TrustedHtml => $this->document($request, $nonce, $tenant, $scope, 'dashboard', 'Painel', $blocks + ['panel' => $panel()]),
            ['panel' => $panel],
            $outcome?->status() ?? 200,
        );
    }

    /** POST of a live component: the fragment for the runtime, the whole page (with the outcome) without JavaScript. */
    private function live(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $body = $request->getParsedBody();
        $posted = is_array($body) ? ($body[LiveRenderer::FIELD_ID] ?? null) : null;
        $target = is_string($posted) && isset(self::LIVE_IDS[$posted]) ? $posted : null;

        return $this->responder()->respond(
            $request,
            $this->liveContext($tenant),
            $this->scope($tenant),
            fn (LiveOutcome $outcome): ResponseInterface => $this->dashboard($request, $nonce, $outcome, $target),
        );
    }

    private function customers(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $term = self::stringQuery($request, 'q', 80);
        $page = self::intQuery($request, 'pagina', 1, 1, 1000);
        if ($this->lab) {
            $delay = self::intQuery($request, 'atraso', 0, 0, 3000);
            if ($delay > 0) {
                usleep($delay * 1000);
            }
        }
        $scope = $this->scope($tenant);
        $frame = fn (): TrustedHtml => Frames::region('customers', $this->results($tenant, $term, $page, $scope), [
            'history' => 'advance',
            'label' => 'Resultados da busca',
            'messages' => $this->messages,
        ]);

        return $this->frames->html(
            $request,
            fn (): TrustedHtml => $this->document($request, $nonce, $tenant, $scope, 'customers', 'Clientes', [
                'search' => $this->forms(Forms::search('/t/' . $tenant . '/clientes', $term), $scope, null, true),
                'customers' => $frame(),
            ]),
            ['customers' => $frame],
        );
    }

    private function contact(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $scope = $this->scope($tenant);
        $action = '/t/' . $tenant . '/contato';
        $form = Forms::contact($action);
        $state = null;
        $status = 200;
        if (strtoupper($request->getMethod()) === 'POST') {
            $result = $this->process($form, $request);
            if ($result->isValid()) {
                $this->session->set('contact.name', $result->data()->string('name') ?? '');

                return $this->frames->redirect($action . '?enviado=1');
            }
            $state = $result->state();
            $status = self::statusOf($result);
        }
        $sent = self::stringQuery($request, 'enviado', 1) === '1' ? $this->session->get('contact.name', '') : null;
        $frame = fn (): TrustedHtml => Frames::region('contact', $this->contactBody($form, $scope, $state, $sent), [
            'label' => 'Formulário de contato',
            'messages' => $this->messages,
        ]);

        return $this->frames->html(
            $request,
            fn (): TrustedHtml => $this->document($request, $nonce, $tenant, $scope, 'contact', 'Contato', ['contact' => $frame()]),
            ['contact' => $frame],
            $status,
        );
    }

    private function laboratory(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $scope = $this->scope($tenant);
        $base = '/t/' . $tenant . '/laboratorio';
        $lab = Frames::region('lab', TrustedHtml::fromTrustedSource(
            '<p data-testid="lab-initial">Conteúdo inicial do laboratório.</p><ul class="demo-links" role="list">'
            . '<li><a href="' . $base . '/hostil" data-testid="lab-load-hostile">Carregar fragmento hostil</a></li>'
            . '<li><a href="' . $base . '/sair" data-testid="lab-exit">Sair do frame (visita completa)</a></li>'
            . '<li><a href="' . $base . '/falha" data-testid="lab-fail">Simular falha do servidor</a></li></ul>',
        ), ['label' => 'Laboratório', 'messages' => $this->messages]);
        // The MVC integration: a template renders a live component through the component registry.
        $live = new LiveMvcComponent($this->registry, $this->renderer, $this->liveContext($tenant), $scope, '/t/' . $tenant);

        return $this->responses->html($this->document($request, $nonce, $tenant, $scope, 'lab', 'Laboratório', ['lab' => $lab], ['live' => $live])->toString());
    }

    /** A deliberately hostile fragment: the runtime must neutralise it before it reaches the document. */
    private function hostile(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        if (FrameRequest::frame($request) === null) {
            return $this->laboratory($request, $nonce);
        }
        $html = '<!DOCTYPE html><html><head><base href="https://example.invalid/"><meta http-equiv="refresh" content="0;url=https://example.invalid/"></head><body>'
            . '<div data-gt-frame="lab" id="lab"><p data-testid="lab-hostile">Fragmento recebido e higienizado.</p>'
            . '<script>window.gtPwned = "script";</script>'
            . '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" alt="" onerror="window.gtPwned=\'onerror\'" data-testid="lab-img">'
            . '<img src="data:image/svg+xml,%3Csvg%3E%3C/svg%3E" alt="" data-testid="lab-svg-img">'
            . '<img srcset="/?gt-ui-live-srcset=1 1x" alt="" data-testid="lab-srcset-img">'
            . '<style>@import url(/?gt-ui-live-style=1);</style><div style="background-image:url(/?gt-ui-live-inline-style=1)" data-testid="lab-inline-style"></div>'
            . '<a href="javascript:window.gtPwned=\'href\'" data-testid="lab-js-link">link</a>'
            . '<iframe src="/?gt-ui-live-iframe=1" srcdoc="&lt;script&gt;parent.gtPwned=1&lt;/script&gt;"></iframe>'
            . '<form action="javascript:window.gtPwned=\'form\'" data-testid="lab-form"><button formaction="javascript:window.gtPwned=\'fa\'">x</button></form>'
            . '<svg><a href="javascript:window.gtPwned=\'svg\'" data-testid="lab-svg-link"><text>t</text></a></svg>'
            . '<div onclick="window.gtPwned=\'click\'" data-testid="lab-handler">conteúdo dinâmico</div>'
            . '</div></body></html>';

        return $this->responses->html($html, 200, ['Vary' => FrameRequest::HEADER]);
    }

    /* ------------------------------------------------------------------------------------------ account actions */

    private function theme(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $result = $this->process(Forms::theme('/tema', 'auto', '/'), $request);
        if (!$result->isValid()) {
            return $this->page($request, $nonce, null, 'error', 'Ação recusada', ['message' => TrustedHtml::text('O tema não foi alterado. Recarregue a página e tente novamente.')], self::statusOf($result));
        }
        $theme = $result->data()->string('theme') ?? 'auto';
        $this->session->set('theme', isset(self::THEMES[$theme]) ? $theme : 'auto');

        return $this->responses->redirect(self::returnPath($result->data()->string('return') ?? '/'), 303);
    }

    private function changeRole(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        $tenant = $this->tenant($request);
        if ($tenant === null) {
            return $this->notFound($request, $nonce);
        }
        $result = $this->process(Forms::role('/t/' . $tenant . '/papel', 'viewer'), $request);
        if (!$result->isValid()) {
            return $this->page($request, $nonce, $tenant, 'error', 'Ação recusada', ['message' => TrustedHtml::text('O papel não foi alterado. Recarregue a página e tente novamente.')], self::statusOf($result));
        }
        $role = $result->data()->string('role') ?? 'viewer';
        $this->session->set('role', isset(self::ROLES[$role]) ? $role : 'viewer');

        return $this->responses->redirect('/t/' . $tenant, 303);
    }

    /* ------------------------------------------------------------------------------------------ building blocks */

    private function responder(): LiveResponder
    {
        // Authorization runs on every protected action, against the server-side role, never against client data.
        $authorizer = new CallbackAuthorizer(static fn (LiveContext $context, string $ability): bool => $ability === 'orders.approve' && $context->attribute('role') === 'manager');

        return new LiveResponder(new LiveProcessor($this->registry, $this->codec, $authorizer), $this->renderer, $this->responses, $this->csrf);
    }

    private function process(FormDefinition $form, ServerRequestInterface $request): SubmissionResult
    {
        return (new FormProcessor($this->csrf))->process($form, Input::fromServerRequest($request), ProcessOptions::defaults()->withLocale('pt_BR'));
    }

    private static function statusOf(SubmissionResult $result): int
    {
        return match ($result->rejection()) {
            null => 422,
            Rejection::CsrfTokenInvalid => 403,
            Rejection::InputTooLarge => 413,
            Rejection::MethodNotAllowed => 405,
            default => 400,
        };
    }

    private function token(): string
    {
        return $this->token ??= $this->csrf->issueToken();
    }

    private function role(): string
    {
        $role = $this->session->get('role', 'viewer');

        return isset(self::ROLES[$role]) ? $role : 'viewer';
    }

    private function themeMode(): string
    {
        $theme = $this->session->get('theme', 'auto');

        return isset(self::THEMES[$theme]) ? $theme : 'auto';
    }

    private function scope(?string $tenant): RenderScope
    {
        return $this->ui->scope(ThemeMode::from($this->themeMode()), $tenant);
    }

    private function tenant(ServerRequestInterface $request): ?string
    {
        $parameters = $request->getAttribute(Route::ATTRIBUTE_PARAMETERS);
        $tenant = is_array($parameters) ? ($parameters['tenant'] ?? null) : null;

        return is_string($tenant) && Catalog::has($tenant) ? $tenant : null;
    }

    private function panel(string $tenant, int $revision, RenderScope $scope): TrustedHtml
    {
        $items = '';
        foreach (Catalog::indicators($tenant, $revision) as $indicator) {
            $items .= '<li class="demo-indicator"><span class="demo-indicator__label">' . self::e($indicator['label']) . '</span>'
                . '<strong class="demo-indicator__value">' . self::e($indicator['value']) . '</strong></li>';
        }
        $link = $scope->render('link', ['href' => '/t/' . $tenant . '?painel=' . ($revision + 1), 'label' => 'Atualizar indicadores', 'variant' => 'button-secondary']);

        return Frames::region('panel', TrustedHtml::fromTrustedSource(
            '<ul class="demo-indicators" role="list" data-testid="panel-indicators">' . $items . '</ul>'
            . '<p class="demo-actions">' . $link->toString() . '</p>',
        ), ['label' => 'Indicadores', 'messages' => $this->messages, 'tag' => 'section']);
    }

    private function results(string $tenant, string $term, int $page, RenderScope $scope): TrustedHtml
    {
        $result = Catalog::search($tenant, $term, $page);
        $summary = '<p class="demo-muted" data-testid="customers-summary">'
            . self::e($result['total'] === 1 ? '1 cliente encontrado' : $result['total'] . ' clientes encontrados')
            . ($term === '' ? '' : ' para “' . self::e($term) . '”') . '.</p>';
        if ($result['items'] === []) {
            return TrustedHtml::join(
                TrustedHtml::fromTrustedSource($summary),
                $scope->render('empty-state', ['title' => 'Nenhum cliente encontrado', 'description' => 'Tente outro termo. Todos os dados são fictícios.']),
            );
        }
        $rows = '';
        foreach ($result['items'] as $customer) {
            $rows .= '<tr data-gt-key="customer-' . $customer['id'] . '"><th scope="row">' . self::e($customer['name']) . '</th>'
                . '<td>' . self::e($customer['segment']) . '</td><td>' . self::e($customer['city']) . '</td></tr>';
        }
        $parts = [TrustedHtml::fromTrustedSource(
            $summary . '<div class="demo-table" role="region" aria-label="Clientes fictícios" tabindex="0"><table>'
            . '<caption class="gt-visually-hidden">Clientes fictícios, página ' . $result['page'] . ' de ' . $result['pages'] . '</caption>'
            . '<thead><tr><th scope="col">Nome</th><th scope="col">Segmento</th><th scope="col">Cidade</th></tr></thead>'
            . '<tbody data-testid="customers-rows">' . $rows . '</tbody></table></div>',
        )];
        if ($result['pages'] > 1) {
            $parts[] = $scope->render('pagination', [
                'current' => $result['page'],
                'total' => $result['pages'],
                'hrefPattern' => '/t/' . $tenant . '/clientes?' . ($term === '' ? '' : 'q=' . rawurlencode($term) . '&') . 'pagina={page}',
                'label' => 'Paginação de clientes',
                'previousLabel' => 'Anterior',
                'nextLabel' => 'Próxima',
                'pageLabel' => 'Página',
            ]);
        }

        return TrustedHtml::join(...$parts);
    }

    private function contactBody(FormDefinition $form, RenderScope $scope, ?FormState $state, ?string $sent): TrustedHtml
    {
        $parts = [];
        if ($sent !== null) {
            $parts[] = $scope->render('alert', [
                'tone' => 'success',
                'toneLabel' => 'Sucesso:',
                'title' => 'Mensagem registrada',
                'message' => 'Obrigado' . ($sent === '' ? '' : ', ' . $sent) . '. Nada foi enviado de verdade: esta demonstração usa somente dados fictícios.',
                'live' => 'polite',
            ]);
        }
        $parts[] = $this->forms($form, $scope, $state, false);

        return TrustedHtml::join(...$parts);
    }

    private function forms(FormDefinition $form, RenderScope $scope, ?FormState $state, bool $compact): TrustedHtml
    {
        $options = RenderOptions::defaults()->withLocale('pt_BR');
        if ($form->requiresCsrf()) {
            $options = $options->withCsrfToken($this->token());
        }
        if ($compact) {
            $options = $options->withoutHeader();
        }

        return (new FormRenderer())->render($form, $scope, $state, $options);
    }

    /** @param array<string, TrustedHtml> $blocks */
    private function page(ServerRequestInterface $request, string $nonce, ?string $tenant, string $view, string $title, array $blocks, int $status = 200): ResponseInterface
    {
        return $this->responses->html($this->document($request, $nonce, $tenant, $this->scope($tenant), $view, $title, $blocks)->toString(), $status);
    }

    /**
     * @param array<string, TrustedHtml> $blocks
     * @param array<string, \GouveaTech\Mvc\View\ComponentInterface> $components
     */
    private function document(ServerRequestInterface $request, string $nonce, ?string $tenant, RenderScope $scope, string $view, string $title, array $blocks, array $components = []): TrustedHtml
    {
        $path = $request->getUri()->getPath();
        $themeForm = $this->forms(Forms::theme('/tema', $this->themeMode(), self::returnPath($path)), $scope, null, true);
        $page = new Page($scope, $title, $tenant, $path, $this->headTags($nonce, $tenant), $themeForm, $this->lab, $blocks);
        $views = new ViewRenderer(new ViewPathResolver([dirname(__DIR__) . '/views']), new ComponentRegistry($components), new HtmlEscaper(), new RenderCoordinator(), 'layout');

        return TrustedHtml::fromTrustedSource($views->render($view, ['page' => $page]));
    }

    private function headTags(string $nonce, ?string $tenant): TrustedHtml
    {
        if ($this->assets === null) {
            $manifest = $this->assetsDirectory . '/asset-manifest.json';
            if (!is_file($manifest)) {
                throw new RuntimeException('The asset manifest is missing. Run "php examples/demo/build-assets.php" first.');
            }
            $this->assets = new HtmlAssetRenderer(new AssetUrlResolver(AssetManifest::load($manifest, false), '/assets'));
        }
        $tags = [];
        foreach (AssetBuilder::STYLESHEETS as $name) {
            $tags[] = $this->assets->stylesheet($name);
        }
        if ($tenant !== null) {
            $tags[] = $this->assets->stylesheet('tenant-' . $tenant . '.css');
        }
        $tags[] = $this->assets->importMap($nonce);
        foreach (AssetBuilder::MODULES as $module) {
            $tags[] = $this->assets->moduleScript($module, $nonce);
        }

        return TrustedHtml::fromTrustedSource(implode("\n", $tags));
    }

    private function notFound(ServerRequestInterface $request, string $nonce): ResponseInterface
    {
        return $this->page($request, $nonce, null, 'error', 'Página não encontrada', ['message' => TrustedHtml::text('Esta página não existe nesta demonstração.')], 404);
    }

    /** A local path to come back to after changing the theme; anything unusual becomes the home page. */
    public static function returnPath(string $path): string
    {
        return preg_match('~\A/(?:[a-z0-9-]+(?:/[a-z0-9-]+)*)?\z~D', $path) === 1 && strlen($path) <= 200 ? $path : '/';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function stringQuery(ServerRequestInterface $request, string $name, int $max): string
    {
        $value = $request->getQueryParams()[$name] ?? '';
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            return '';
        }

        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? ''), 0, $max, 'UTF-8');
    }

    private static function intQuery(ServerRequestInterface $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->getQueryParams()[$name] ?? null;
        if (!is_string($value) || preg_match('/\A[0-9]{1,6}\z/D', $value) !== 1) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }
}
