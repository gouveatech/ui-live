# GouveaTech UI Live

PHP-first reactivity for server-rendered interfaces. PHP stays the source of truth: the server renders HTML,
and a small native ES module updates parts of the page without a full reload. Every flow also works with
JavaScript disabled.

- **HTML frames** (`data-gt-frame`): links and forms inside a frame replace only that region, with loading and
  error states, history, cancellation, protection against stale responses and focus management.
- **Declarative controllers** (`data-gt-controller`): small ES classes registered explicitly, connected and
  disconnected with the DOM, with declarative events (`data-gt-action`) whose listeners are always cleaned up.
- **Live components**: typed PHP components with an explicit state schema and a closed list of actions. The state
  round-trips through the browser as an HMAC-signed token bound to the component, the application, the tenant,
  the session or identity, the format version and an expiry time.

No React, Vue, Tailwind, Node.js, NPM or bundler is needed, now or at build time.

| | |
|---|---|
| Package | `gouveatech/ui-live` |
| Version | 0.2.0 |
| PHP | `>=8.1 <8.6` |
| Licence | Source-available: MIT + Commons Clause 1.0 + GouveaTech commercial integration and attribution addendum |
| Runtime | `resources/js/ui-live.mjs`: 27.2 KB raw, 21.5 KB minified, 6.6 KB minified + gzip |

## Installation

```bash
composer require gouveatech/ui-live:^0.2.0
```

Required: `gouveatech/security` (HMAC, CSRF), `gouveatech/http` (responses), `gouveatech/ui` (components,
escaping, themes), `gouveatech/mvc` (template integration) and `gouveatech/assets` (hashed, SRI-protected
publication of the runtime). `gouveatech/core` comes with `gouveatech/mvc`, so the container integration is
always available. Optional integrations: `gouveatech/authorization`, `gouveatech/multitenant`,
`gouveatech/session` and `gouveatech/form-builder`.

## A live component

```php
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\UiLive\Action\{Action, Actions};
use GouveaTech\UiLive\Component\LiveComponentInterface;
use GouveaTech\UiLive\Context\LiveContext;
use GouveaTech\UiLive\Render\LiveView;
use GouveaTech\UiLive\State\{Property, StateSchema, Values};

final class Counter implements LiveComponentInterface
{
    public function name(): string { return 'shop.counter'; }

    public function schema(): StateSchema
    {
        return new StateSchema(
            Property::int('count', 0, 0, 999),                       // server-only: the browser cannot set it
            Property::enum('step', ['1', '5'], '1')->writable(),     // the only field the browser may change
        );
    }

    public function actions(): Actions
    {
        return new Actions(
            Action::define('increment', fn (Values $s): array => ['count' => min(999, $s->int('count') + (int) $s->string('step'))])->public(),
            Action::define('reset', fn (): array => ['count' => 0])->requires('counter.reset'),   // checked on every call
        );
    }

    public function mount(array $props, LiveContext $context): array { return ['count' => 0]; }

    public function render(LiveView $view): TrustedHtml
    {
        return TrustedHtml::join(
            $view->ui('badge', ['label' => (string) $view->state()->int('count')]),
            $view->action('increment', 'Add', variant: 'primary'),
            $view->action('reset', 'Reset'),
        );
    }
}
```

The page renders it with `LiveRenderer::mount()` and answers its posts with `LiveResponder::respond()`:

```php
$context = new LiveContext('shop', $tenantId, SessionBinding::of($session), $csrfToken, ['role' => $role]);
$html = $renderer->mount($registry->get('shop.counter'), $context, $scope, '/painel', id: 'counter');

// POST /painel: the runtime gets the re-rendered region; without JavaScript the page is rendered again.
return $responder->respond($request, $context, $scope, fn (LiveOutcome $outcome) => $this->page($outcome));
```

`examples/basic-usage.php` runs a complete round trip (render, action, tampering, forbidden action, other
tenant) with only the required packages.

## Frames

```php
use GouveaTech\UiLive\Frame\{Frames, FrameResponses};

$frame = fn () => Frames::region('customers', $this->table($page), ['history' => 'advance', 'label' => 'Results']);

return $frames->html($request, fn () => $this->layout(['customers' => $frame()]), ['customers' => $frame]);
```

The same URL always returns a full page. When the runtime asks for one frame (`X-GT-Frame: customers`) the
page may answer with only that frame. A link or form outside a frame can target one with
`data-gt-frame-target="customers"`; `_top` leaves the frame. A response header `X-GT-Visit: <path>` turns a
frame request into a full visit.

## Runtime

Publish `UiLiveAssets::catalog()` with `gouveatech/assets`. The import map and the module script are then
rendered with SRI and the page's CSP nonce:

```js
import { register, Controller } from 'gouveatech-ui-live/ui-live.mjs';

class Search extends Controller {
  connect() { this.listen(this.element, 'input', () => this.element.querySelector('form').requestSubmit()); }
}
register('search', Search);
```

The runtime starts on its own (`<meta name="gt-ui-live" content="manual">` disables that). Exports: `start`,
`stop`, `register`, `Controller`, `visit`, `cancel`, `morph`, `sanitize` and `version`.

## Demo

```bash
php examples/demo/build-assets.php
php -S 127.0.0.1:8090 -t examples/demo/public examples/demo/public/index.php
```

Two fictitious tenants (Aurora and Boreal), a reactive counter, a dynamic search with pagination, a form
validated by Form Builder, a panel updated by a frame, an approval protected by authorization, light, dark
and tenant themes, all of it working without JavaScript as well. The signing key comes from
`GT_UI_LIVE_DEMO_SECRET` or is generated in `build/demo/state.key`. All data is synthetic.

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): layers, request flow, the runtime and the morph.
- [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md): assets, attackers, guarantees and limits.
- [docs/CONTRACTS.md](docs/CONTRACTS.md): public contracts, including those reserved for the future DataGrid,
  Calendar, Dashboard and Admin components.
- [SECURITY.md](SECURITY.md): reporting and the security rules in short.
- [docs/ai/README.md](docs/ai/README.md) and [llms.txt](llms.txt): a guide for AI coding assistants.

## Quality

`composer check` runs `composer validate --strict`, PHP lint, the ES module audit, PHPUnit, PHPStan at the
maximum level without a baseline, and `composer audit`. `composer browser` runs the real-browser
homologation (Chrome over the DevTools protocol, from PHP). `composer consumer` installs the committed
archive in a clean project, with the standard and the authoritative autoloader.

## Licence

Source-available under MIT, Commons Clause 1.0 and the GouveaTech commercial integration and attribution addendum. See [LICENSE](LICENSE). Version `v0.1.0` remains under its original MIT terms.
