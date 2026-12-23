# Architecture

UI Live adds partial updates to pages that PHP renders in full. The server stays the source of truth for HTML,
state and permissions. The browser runtime only moves forms and links into the background and morphs the
answer into place. Without the runtime, every link and form is an ordinary navigation and the page renders
in full.

## Layers

| Layer | Namespace | Role |
|---|---|---|
| State | `State` | `Property`, `StateSchema` and `Values`: the closed set of primitive types a state may hold, validated strictly. |
| Components | `Component`, `Action` | `LiveComponentInterface`, the explicit `LiveRegistry`, and `Action`/`Actions`: the closed list of callable actions, each with a policy. |
| Context | `Context` | `LiveContext`: application, tenant, binding (session or identity), CSRF token and authorizer attributes. |
| Security | `Security` | `StateCodec`, `StateKey`, `StateKeyring`: the signed, not encrypted, state token. |
| Rendering | `Render` | `LiveRenderer`, `LiveView`, `LiveMessages`: the progressively enhanced region and its localized texts. |
| HTTP | `Http` | `LiveSubmission` (wire parsing), `LiveProcessor` (the fixed order of checks), `LiveResponder` (transport checks and responses). |
| Frames | `Frame` | `Frames::region()`, `FrameResponses`, `FrameRequest`. |
| Authorization | `Authorization` | `LiveAuthorizerInterface`; `DenyAllAuthorizer` is the default; `CallbackAuthorizer`. |
| Integrations | `Integration\*` | Assets, Core, MVC, Authorization, Multitenant and Session adapters. |
| Runtime | `resources/js/ui-live.mjs` | One dependency-free ES module, plus `resources/css/gouveatech-ui-live.css`. |

Dependencies point one way: State and Context depend on nothing in the package. Security depends on State and
Context. Rendering depends on Security. HTTP depends on Rendering. Integrations depend on the core layers and
on their optional package, never the reverse.

## A live request

```
browser                          page (PHP)                         UI Live
  | POST /painel (form fields)      |                                  |
  |-------------------------------->| LiveResponder::respond()         |
  |                                 |  1. POST, urlencoded, body size  |
  |                                 |  2. same origin                  |
  |                                 |  3. CSRF (header or _token)      |
  |                                 |  LiveSubmission::parse()         |
  |                                 |  4. flat fields, limits, UTF-8   |
  |                                 |  LiveProcessor::process()        |
  |                                 |  5. registered component         |
  |                                 |  6. StateCodec::open()           |
  |                                 |  7. writable fields only         |
  |                                 |  8. registered action            |
  |                                 |  9. arguments validated          |
  |                                 | 10. authorization (per call)     |
  |                                 | 11. handler; result validated    |
  |<--------------------------------|  re-rendered region (runtime)    |
  |                                 |  or the whole page (no JS)       |
```

With the runtime, the request carries `X-GT-Live: <instance id>` and `X-CSRF-Token`. The answer is the
component's region as `text/html`, or `{"error": "<code>"}` with the failure's status (400, 403, 404, 405,
409, 413, 415 or 422). Without the runtime, the page callback receives a `LiveOutcome` and renders the whole
page with the result, or with the failure shown in the component, and answers with the outcome's status.

The live form posts to the page that rendered it (`action` is a local path, checked by
`LiveRenderer::assertLocalPath()`). So the no-JavaScript flow is the same request without the header.

## The signed state

```
v1.<key id>.<base64url(JSON {c, a, t, iat, exp, d})>.<base64url(HMAC-SHA256)>
MAC = HMAC(secret, "gouveatech/ui-live:state:v1\n" + key id + "\n" + payload + "\n" + binding)
```

`c` is the component, `a` the application, `t` the tenant, `iat`/`exp` the issue and expiry times, and `d` the
values. The binding (a session id or an identity) enters the MAC only and never the token, so a session
identifier never reaches the page. `open()` checks, in order: size (at most 4096 bytes), format, version, key,
signature (constant time), claims structure, expiry (60 s clock skew), component, application, tenant and,
last, every value against the schema. Keys rotate through `StateKeyring`: the active key signs, and previous
keys still verify until the tokens they signed have expired.

## Rendering

`LiveRenderer::render()` writes:

```html
<div id="counter" class="gt-live" data-gt-live="shop.counter" data-gt-live-writable="step" data-gt-loading-label="…">
  <form method="post" action="/painel" data-gt-live-form>
    <input type="hidden" name="_token" …><input type="hidden" name="_gt_live" …>
    <input type="hidden" name="_gt_live_id" …><input type="hidden" name="_gt_live_state" …>
    <button type="submit" name="_gt_live_action" value="$refresh" hidden tabindex="-1">…</button>
    … the component's markup: action buttons (name="_gt_live_action" value="increment"), writable fields …
  </form>
  <div class="gt-live__status" role="status" aria-live="polite" data-gt-live-status></div>
</div>
```

Each component renders in its own UI scope (`Ui::scope()` with an id prefix derived from the instance id), so
ids it generates never collide with the page's ids, and stay the same across renders. The morph keeps element
identity that way.

## The runtime

One ES module, no imports, no globals besides its module state. It listens at the document level for
`click`, `submit`, `input`, `change` and `popstate`, and watches `data-gt-controller` and `data-gt-action`
changes with a `MutationObserver`.

- **Frames.** A same-origin link or form inside a `data-gt-frame` (or aimed at one with
  `data-gt-frame-target`) is fetched with `X-GT-Frame: <id>`. The element with the same frame id is taken
  from the response and morphed in. Each frame has one request in flight: a new one aborts the previous one,
  and a sequence number drops late answers. `data-gt-frame-cancel="<id>"` aborts it. `data-gt-history="advance"`
  pushes the final URL, and Back/Forward reload the frame from the URL. A response without the frame on a
  GET falls back to a full navigation. A 5xx response or a network error shows an accessible error with a
  retry link. `X-GT-Visit` turns the answer into a full visit.
- **Live components.** The live form is posted in the background. Writable text fields submit on `input`
  (debounced by `data-gt-live-debounce`), and choices on `change`. One request per component is in flight,
  with the same abort and sequence rule. `stop()` cancels pending live debounces and requests; removing a live
  root from the document cancels its pending work.
- **Parsing and cleaning.** Responses are parsed with `DOMParser` (inert: scripts do not run while parsing).
  `sanitize()` then removes `script`, `style`, `base`, `meta`, `link`, `object`, `embed`, frames, `noscript` and
  declarative shadow roots, every `on*` attribute, inline `style`, `srcset`, `srcdoc` and `formtarget`, and
  `javascript:`, `vbscript:` and `data:` URLs (except raster `data:image/*` on `img`).
- **Morph.** Children are matched by `id` or `data-gt-key` first, then by position and kind. Attributes are
  synchronized. The focused control keeps its value and selection, and `data-gt-preserve-value` controls keep
  their value. `data-gt-persist` subtrees are never touched. Unmatched nodes are imported, never parsed from
  strings again.
- **Controllers.** `register(name, Class)` is explicit and final. Elements with `data-gt-controller="name"`
  get one instance each. `connect()` runs when it appears and `disconnect()` when it leaves. Listeners added
  with `listen()` go through one `AbortController` per instance and are removed on disconnect.
  `data-gt-action="click->name#method"` calls only methods the subclass declares itself, never `Controller`
  internals (`constructor`, `connect`, `listen` and the rest are reserved). Each current descriptor is bound
  once per element; changing or removing the attribute removes the old listener.
- **Events.** `gt:frame-start`, `gt:frame-load`, `gt:frame-error` and `gt:live-update` bubble from the region.

Nothing in the runtime evaluates code: no `eval`, `Function`, `innerHTML`, `outerHTML`, `insertAdjacentHTML`,
`document.write`, dynamic `import()` or string timers. `scripts/check-modules.php` enforces this on the token
stream, and `RuntimeSourceTest` does so in PHPUnit.

## Accessibility

- Regions are marked `aria-busy` while loading. The loading text is announced only after 400 ms, so fast
  answers stay silent.
- Errors use `role="alert"`. Server-rendered failures carry a visually hidden prefix in the page language
  (`LiveMessages`).
- Status regions are `aria-live="polite"`. Frames with a label become `role="region"` and receive focus after a
  navigation that asks for it. The focused control and its selection survive the morph.
- The stylesheet respects `prefers-reduced-motion`, forced colours (system colours and outlines) and the UI
  focus ring token.

## Integrations

- **Assets:** `UiLiveAssets::catalog()` for `gouveatech/assets`: hashed files, SRI and an import map entry
  `gouveatech-ui-live/ui-live.mjs` under the page's CSP nonce.
- **Core:** `UiLiveServiceProvider` registers the codec, registry, renderer, processor and frame responses
  as singletons. The responder stays per request.
- **MVC:** `LiveMvcComponent` mounts a live component from a template: `$this->component('live', […])`.
- **Authorization:** `AuthorizationManagerAuthorizer` maps an ability to an `AuthorizationRequest`. A null
  request denies.
- **Multitenant:** `TenantBinding::of()` is the canonical tenant id for `LiveContext`.
- **Session:** `SessionBinding::of()` binds state to the session; `regenerate()` invalidates earlier state.
