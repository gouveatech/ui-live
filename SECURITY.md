# Security policy

## Reporting

Report vulnerabilities privately through GitHub's "Report a vulnerability"
(https://github.com/gouveatech/ui-live/security/advisories/new). Do not open a public issue.

## Supported versions

| Version | Supported |
|---|---|
| 0.1.x | yes (once released) |

## Rules in short

- State is **signed, not encrypted**. Never put secrets or data the page must not show in a component's state.
- The signature proves where the state came from, **not what the user may do**. Protect every action with
  `requires()` and an authorizer. The default authorizer denies everything.
- Signed state can be **replayed** within its TTL for the same session or identity. Make actions with
  external effects idempotent, or guard them with server-side state.
- Bind state to the session or identity (`SessionBinding`) and to the tenant (`TenantBinding`). Regenerate the
  session at login.
- Keep the signing keys out of the repository. Rotate them with `StateKeyring`, keeping the previous key for at
  least one TTL.
- Serve pages with a strict CSP: `script-src 'self' 'nonce-…'`, `base-uri 'none'`, and no `unsafe-inline`.
  The runtime needs nothing else.
- Records referenced in state must still be loaded through the tenant's scope.

See [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md) for the guarantees, the limits and how each is tested.
