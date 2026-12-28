# Changelog

All notable changes are recorded here. The format follows Keep a Changelog and the project uses semantic
versioning.

## [0.2.1] - 2026-12-28

- Composer requirements now accept the source-available releases of the GouveaTech libraries: `gouveatech/assets` ^0.1.0 || ^0.2.1, `gouveatech/http` ^0.1.0 || ^0.2.3, `gouveatech/mvc` ^0.1.0 || ^0.2.0, `gouveatech/security` ^0.1.1 || ^0.2.0, `gouveatech/ui` ^0.1.1 || ^0.2.0.
  Without this, this package could not be installed together with their newer versions.
- `LICENSE` now names this release among the versions it applies to. The license terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## [0.2.0] - 2026-12-28

### Changed

- Apply the approved source-available license terms: MIT, Commons Clause 1.0 and the GouveaTech commercial integration and attribution addendum. The PHP API and runtime requirements are unchanged; published `v0.1.0` remains under its original MIT terms.

## [0.1.0] - 2026-12-23

### Fixed

- Keep declarative controller listeners in sync when `data-gt-action` changes or is removed.
- Cancel pending live debounces and requests on `stop()` or component removal, and ignore late responses.
- Leave live forms with file controls to native multipart submission instead of intercepting them as empty URL-encoded requests.
- Remove stylesheet elements, inline styles and `srcset` from partial responses before applying them.

### Added

- First stable release:
  - HTML frames (`data-gt-frame`): partial navigation and form submission, loading and error states,
    redirects, history, cancellation, protection against stale responses, focus management, and a full
    fallback without JavaScript.
  - Declarative controllers (`data-gt-controller`, `data-gt-action`, `data-gt-target`): explicit
    registration, connect and disconnect, and listeners removed on disconnect.
  - Live components: typed state schema with primitive types only, a closed action list with an authorization
    policy per action, mass-assignment protection, and HMAC-SHA256 signed state (format `v1`) bound to
    component, application, tenant, session or identity, and expiry, with key rotation.
  - HTTP entry point with method, media type, size, same-origin and CSRF checks, and stable failure codes.
  - A dependency-free ES module runtime (`ui-live.mjs`): inert parsing and cleaning of responses, and a morph
    that keeps focus, selection, typed values, element identity, controllers and persistent regions.
  - A stylesheet on the Design System tokens: loading and error states, reduced motion and forced colours.
  - Integrations with Assets, Core, MVC, Authorization, Multitenant and Session.
  - An executable demo with two fictitious tenants, and `examples/basic-usage.php`.
