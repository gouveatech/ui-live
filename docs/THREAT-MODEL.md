# Threat model

## Assets

- The integrity of component state: counters, selections, identifiers of records a component works on.
- The application's authorization decisions.
- Tenant separation.
- The session identifier and the state signing keys.
- The page itself: no script injection, no change of base URL, no navigation hijack.

## Attackers

1. A visitor who edits the page, the form fields or the requests (devtools, a proxy, a script).
2. Another site that tries to make the visitor's browser post (CSRF, cross-site requests).
3. A user of tenant A who replays state or requests against tenant B.
4. Hostile content that reaches a partial response (stored XSS in data the server renders).
5. A network attacker. Out of scope: TLS is the application's job.

## Guarantees

| Threat | Control |
|---|---|
| Edited state | HMAC-SHA256 over the claims with a domain separator and the key id, verified in constant time before anything is decoded. Any change is `state_invalid` (400). |
| State from another component, application or tenant | The claims are compared with the request's component and `LiveContext`: `context_mismatch` (403). |
| State from another session or identity | The binding enters the MAC: another session sees a bad signature (`state_invalid`). With `SessionBinding`, `regenerate()` at login invalidates earlier state. |
| Old state | An `exp` claim (TTL up to 24 h, 1 h by default, 60 s skew): `state_expired` (409). |
| Arbitrary objects | The state holds only booleans, integers, finite floats, bounded UTF-8 strings, enumerations, bounded lists and fixed shapes (depth at most 4). JSON is decoded into arrays, never objects, and `unserialize()` is never used. |
| Mass assignment | Only properties declared `writable()` accept a submitted field. Anything else is `mass_assignment` (400). The result of every handler is validated as a complete state. |
| Calling arbitrary methods | The browser names an action. Actions are the closed list from `actions()`, looked up by exact name. Names like `__construct` or `render` are unknown actions. PHP methods are never called by name. |
| Missing authorization | Every action declares `requires($ability)` or `public()`; an `Actions` list with an action that has neither is refused when it is built. A protected action is authorized on every call. The default authorizer denies everything, and only a strict `true` allows. |
| CSRF | The `CsrfProtector` from `gouveatech/security` checks the `X-CSRF-Token` header or the `_token` field on every live POST. |
| Cross-site requests | `Sec-Fetch-Site` must be `same-origin` when present. Otherwise `Origin`, when present, must equal the request's origin or an exactly configured trusted origin. |
| Oversized or malformed payloads | Body size, number of fields, name and value sizes and argument count are limited before parsing. Bracket names, repeated names, invalid UTF-8, unexpected `_` fields and wrong content types are refused. |
| Script or CSS injection through partial responses | Responses are parsed inertly and cleaned (`sanitize()`), including script/style elements, inline styles, executable URL schemes and responsive image URLs. The runtime never writes HTML strings. Under a strict CSP (`script-src 'self' 'nonce-…'`, no `unsafe-inline`), injected scripts would be blocked even if a cleaning rule were missed. |
| Navigation hijack | The runtime only fetches same-origin http(s) URLs (`fetch` with `mode: 'same-origin'`). `X-GT-Visit` is followed only to the same origin. An invalid `data-gt-frame-target` falls back to the browser's own navigation. |
| Leaking secrets | The binding and the keys never leave the server. `StateKey` and `LiveContext` hide secrets from `var_dump()` and refuse serialization. Failure messages name the rule, never the value. |

## Limits (by design)

- **Signed, not encrypted.** Anyone who has the page can read the state claims, including the tenant id and
  every value. Never put secrets, personal data that the page should not show, or authorization facts in
  state.
- **No replay prevention.** Within its TTL and for the same binding, a token can be posted again: the same
  action on the same state gives the same result. Actions with effects outside the state (payments, emails,
  stock) must be idempotent or guarded by server-side state, such as a database row or a nonce kept by the
  application.
- **Signature is not authorization.** A valid token proves that the server rendered that state for that
  context. It says nothing about what the user may do now. Authorization is checked on every call, and
  records referenced in state must still be loaded through the tenant's scope (the demo refuses another
  tenant's order this way).
- **`Sec-Fetch-Site` and `Origin`.** The library cannot know its own host, because `gouveatech/http` does
  not trust the `Host` header. When a client sends neither header (old browsers, non-browser clients), the
  same-origin check passes, and the CSRF token remains the control.
- **Trusted Types are not enforced.** `DOMParser.parseFromString()` is a Trusted Types sink. A page that
  enforces `require-trusted-types-for 'script'` must provide a policy, and that is not supported in 0.1.0.
- **A CSP report on hostile fragments.** When a response carries `<base>`, the browser reports a `base-uri`
  violation while parsing it inertly, before `sanitize()` removes the element. Nothing is applied. The
  report is expected and harmless.
- **Uploads.** Forms containing file controls are left to the browser's native submission. The runtime does
  not serialize them as URL-encoded frame or live requests; applications handle multipart uploads through a
  regular endpoint. File controls are not live-updated.
- **The morph is not a security boundary.** It keeps user input, focus and `data-gt-persist` regions. It does
  not re-validate anything the server sent: the server's escaping (`gouveatech/ui`) is the boundary for
  markup.

## Verification

- PHPUnit: tampering, expiry, wrong component, application, tenant and session, key rotation, mass assignment,
  malformed payloads, CSRF, cross-site, forbidden actions, undeclared methods, XSS escaping, limits, and the
  demo in process.
- `scripts/browser-check.php` (real Chrome): a hostile fragment (scripts, handlers, `javascript:` URLs,
  `base`, `meta`, SVG data images) neutralized, no CSP violation under a strict policy in any scenario except
  the expected `base-uri` report, tampered state rejected with accessible feedback, and the authorization
  denial shown.
- `scripts/check-modules.php`: no forbidden API in the runtime's token stream.
