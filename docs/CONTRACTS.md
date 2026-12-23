# Public contracts

Everything not listed here (or marked `@internal`) may change in a minor release before 1.0.

## PHP

| Contract | Promise |
|---|---|
| `LiveComponentInterface` | `name()`, `schema()`, `actions()`, `mount()`, `render()`. The component is stateless itself. |
| `LiveRegistry` | An explicit registry: `register()`, `has()`, `get()`, `names()`. A duplicate name is an error. |
| `Property`, `StateSchema`, `Values` | The closed type set (`bool`, `int`, `float`, `string`, `enum`, `list`, `shape`, `nullable()`), strict validation, `writable()`. |
| `Action`, `Actions` | `define()`, `requires()` or `public()` (exactly one of them), `arguments()`. The handler receives `(Values $state, Values $arguments, LiveContext $context)` and returns `Values` or the changed values. |
| `LiveAuthorizerInterface` | `allows(LiveContext, string $ability, string $component, Values $state): bool`, called on every protected action. |
| `LiveContext` | `application`, `tenant`, the binding (secret), `csrfToken`, scalar `attributes`. |
| `StateCodec`, `StateKey`, `StateKeyring` | Token format `v1` (see ARCHITECTURE.md). The format version changes if the wire format changes. |
| `LiveRenderer` | `mount()`, `render()`, the reserved field names (`_token`, `_gt_live`, `_gt_live_id`, `_gt_live_state`, `_gt_live_action`) and `$refresh`. |
| `LiveView` | `state()`, `context()`, `scope()`, `messages()`, `ui()`, `id()`, `action()`, `refresh()`. |
| `LiveResponder`, `LiveProcessor`, `LiveSubmission`, `LiveRequestLimits` | The order of checks and the failure codes. |
| `LiveFailure` | Stable codes and statuses: `method_not_allowed` 405, `unsupported_media_type` 415, `payload_too_large` 413, `malformed` 400, `cross_site` 403, `csrf` 403, `unknown_component` 404, `unknown_action` 400, `state_invalid` 400, `state_expired` 409, `context_mismatch` 403, `mass_assignment` 400, `invalid_input` 422, `forbidden` 403. |
| `LiveOutcome`, `LiveResult` | What a page receives without JavaScript. |
| `Frames`, `FrameResponses`, `FrameRequest` | `region()` options (`history`, `label`, `tag`, `messages`), `html()`, `redirect()` (303), `visit()` (`X-GT-Visit`). |
| `LiveMessages` | The keys `loading`, `error`, `retry`, `expired`, `forbidden`, `invalid`, `update`, `errorLabel`, `warningLabel`; built-in `pt-BR` and `en-US`. |

## HTML and HTTP

| Name | Meaning |
|---|---|
| `data-gt-frame="<id>"` | A frame. It also has `id="<id>"`. |
| `data-gt-frame-target="<id>\|_top"` | Aims a link or form, or every one inside the element, at a frame, or out of frames. |
| `data-gt-history="advance\|replace"` | How a frame changes the URL. |
| `data-gt-frame-cancel="<id>"` | A control that aborts the frame's request. |
| `data-gt-live`, `data-gt-live-form`, `data-gt-live-writable`, `data-gt-live-debounce`, `data-gt-live-status` | Rendered by `LiveRenderer`. They are not authored by hand. |
| `data-gt-loading-label`, `data-gt-error-label`, `data-gt-retry-label`, `data-gt-expired-label`, `data-gt-forbidden-label`, `data-gt-invalid-label` | Localized texts the runtime shows. |
| `data-gt-controller="a b"` | Controllers attached to the element. |
| `data-gt-action="event->name#method"` | A declarative event bound to a controller method. |
| `data-gt-target="name.key"` | An element a controller finds with `target()`/`targets()`. |
| `data-gt-key="<key>"` | Element identity for the morph when there is no `id`. |
| `data-gt-persist` | A subtree the morph never changes. |
| `data-gt-preserve-value` | A control whose value the morph keeps. |
| `data-gt-state="loading\|error"`, `aria-busy` | Set by the runtime, for styling. |
| `X-GT-Frame`, `X-GT-Live`, `X-CSRF-Token` | Request headers sent by the runtime. |
| `X-GT-Visit` | A response header that turns a frame answer into a full visit. |
| `gt:frame-start`, `gt:frame-load`, `gt:frame-error`, `gt:live-update` | Bubbling DOM events. |
| `<meta name="gt-ui-live" content="manual">` | Do not start the runtime automatically. |

## JavaScript

`start()`, `stop()`, `register(name, Class)`, `Controller` (`element`, `name`, `signal`, `connect()`, `disconnect()`,
`listen()`, `target()`, `targets()`, `dispatch()`), `visit(href, {frame, method, body, history, focus})`,
`cancel(id)`, `morph(target, source)`, `sanitize(root)` and `version`.

## Contracts reserved for future components

These packages are planned in the framework roadmap and **are not implemented in 0.1.0**. They must be built on
the contracts above, without new runtime APIs that run code from the server, and keep the full no-JavaScript
fallback.

### DataGrid

- **The server owns the page.** Sorting, search, filters and the page number live in the query string, and a
  `DataLayer` page is rendered on the server. The grid is a frame with `data-gt-history="advance"`, so links
  and filter forms work without JavaScript and Back/Forward restore the view.
- **Row identity.** Each row has `data-gt-key="<record id>"`, so the morph keeps focus and selection on the row
  across pages and sorts.
- **Bulk selection** is a live component whose state holds only the selected ids (`Property::list` of `int`
  with a bounded size) and the page signature. Bulk actions are `requires()` actions. The handler must load
  every id again through the tenant scope and the authorizer, never trusting the list itself.
- **Responsiveness.** Rows become cards at 768 px and below, with no horizontal scroll.

### Calendars

- Month, week and agenda views are frames. Navigation (previous, next, today, view) uses ordinary links with
  dates in the query string.
- Event editing goes through Form Builder forms posted into a frame. Drag and drop is an optional controller
  that ends in the same form post, so the server validates it like any other change.
- The state holds only the visible range and view (enum, ISO date strings with a pattern), never the event
  data.

### Dashboards

- Each widget is a frame with its own URL. Deferred loading is a link the page renders as a fallback, which a
  controller follows when the widget becomes visible.
- KPI cards come from `gouveatech/ui`. Refresh actions are `$refresh` or a frame reload, never polling code
  sent by the server.

### Admin

- A `Resource` declares the list (a DataGrid), the form (Form Builder) and the actions. Each action maps to a
  live action with `requires('<resource>.<action>')`, checked through `AuthorizationManagerAuthorizer`.
- Menus and global search are rendered according to authorization on the server. Hiding a control is never
  the control: the action is authorized again on every call.
- Overrides replace views or components through the MVC component registry, never by injecting scripts.
