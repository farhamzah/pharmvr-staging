# PHVR-ADMIN-001 · Migration decision

**Decision for this task:** Laravel Blade remains the canonical admin. Existing routes, CSRF, session auth, authorization gates and server models already support day-to-day administration. This branch improves that surface directly. No third admin is created, and the dormant Next app is untouched.

**Why defer a Next switch:** the Flutter README marks it dormant; ownership maps `admin/` to Flutter; its `/admin` API client has useful coverage but lacks Blade parity for documents/settings/VR session detail, and its `(admin)` demo route group contains fixed KPI content. Bearer token storage and production integration need security/owner review. The old Next-first decision document is historical evidence, not current authorization.

**Migration gate for a future PM task:** choose a single canonical route; allocate Flutter write ownership; inventory every page/permission/API; establish data and error-state parity; agree session versus bearer auth; remove demo content only with owner approval; verify private deployment topology and rollback. No migration is performed here.
