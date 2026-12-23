# UI Live for AI coding assistants

Read this before you generate code that uses `gouveatech/ui-live`.

## Do

- Render the whole page on the server first. A frame or a live component is an enhancement: every link and form
  must also work as a normal navigation (the same URL returns the full page).
- Declare the full state in `schema()`. Mark only the fields the user edits as `writable()`. Everything else is
  read-only for the browser.
- Give every action `requires('<resource>.<verb>')` unless any visitor may run it. Then use `public()`.
- Load records referenced in state (ids) again through the tenant's scope, and check the authorizer, inside the
  handler.
- Build `LiveContext` from the resolved tenant (`TenantBinding::of()`) and the session (`SessionBinding::of()`)
  or the authenticated identity. Pass the CSRF token of the request.
- Render markup only through `gouveatech/ui` components, `Element::render()` and `LiveView` helpers, which
  escape everything.
- Serve a strict CSP with a nonce and publish the runtime through `UiLiveAssets::catalog()` (gouveatech/assets).
- Give frames a `label` when they are landmarks. Use `history: 'advance'` for lists, search and pagination.

## Never

- Put secrets, tokens, personal data the page does not show, prices the user must not change, or permissions
  in state. State is signed, **not encrypted**.
- Treat a valid signature as permission. Authorization is checked on every call.
- Assume a token cannot be reused. Make effects idempotent or guard them on the server.
- Add `eval`, `new Function`, `innerHTML`, inline scripts, inline handlers or `unsafe-inline` to make something
  work. Write a controller and `register()` it.
- Accept objects, closures or free-form arrays in state. Use `Property::shape()` and `Property::list()`.
- Post a live form to another origin, or set `action` to a full URL. It must be a local path.

## Minimal recipe

1. A class implementing `LiveComponentInterface`, registered in a `LiveRegistry`.
2. `$renderer->mount($component, $context, $scope, '/current/path', id: 'my-id')` in the page.
3. On POST to the same path: `$responder->respond($request, $context, $scope, fn (LiveOutcome $o) => $page($o))`.
4. The runtime and stylesheet published with `UiLiveAssets::catalog()`.

See `examples/basic-usage.php` (no server needed) and `examples/demo/` (the full demo with two tenants).
