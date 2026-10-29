# PHVR Evidence Authenticity Threat Model v1

Scope: Laravel `af893ff` plus the PHVR-W0-001 Admin exception repair, WebXR `ec62f9d`, Flutter checkpoint `4f08d03`. This is a source security review, not a penetration-test certificate, physical-action attestation, or authorization to implement Wave 2. All existing PHVR-001/002 integrity controls remain requirements.

## Assets and trust boundaries

Protect account/session ownership; assessment snapshots, selected options and backend scores; pretest-completion eligibility; VR completion-rule snapshots and hashes; accepted evidence rows; final completion facts; learning progress; provenance and historical records used for research. Protect access/handoff/device tokens and prevent them from entering screenshots, HAR, logs or research exports.

Trusted for the present model: authorized Laravel code, its configured database and transaction/locking boundary, server-side rules and credential issuance. This assumes trusted deployment configuration and privileged administrators; a database/server administrator compromise is outside what browser request validation can repair. MySQL disposable tests validate selected database behavior, not production configuration.

Untrusted: browser JavaScript, localStorage, scene/store state, timestamps, score/duration/mistake payloads, device pose, clients claiming to be a headset, network-delayed/repeated requests, and arbitrary JSON from an authenticated user. Flutter/WebXR are presentation and activity-reporting clients; possession of a token identifies an account, not an honest 3D action. Device binding is an authorization input, not proof of a physical device or learner presence.

```text
Learner / modified browser
  ├─ generic events/telemetry ──> authenticated API ──> event rows
  └─ dedicated step-complete ──> owner/status/scene/frozen-rule check
                                └─ deduplicated accepted step row
                                     └─ required-set verification at finish
                                          └─ immutable server completion facts

3D action ── client code mapping ──> dedicated request
              ^ NOT an independently trusted physical-action boundary
```

## Source-backed current controls

| Boundary | Current control and limitation |
|---|---|
| Generic telemetry | `WebxrSessionController::storeEvent()` stores client event data. Even `event_category=step_complete` is not sufficient: `VrSessionIntegrityService::acceptedEvidence()` reads completed `VrStepCompletion` rows, not event labels. Telemetry score/time remains untrusted. |
| Dedicated WebXR endpoint | `routes/api.php` places `/api/v1/vr/webxr/sessions/{session}/step-complete` under Sanctum and rate limiting. `WebxrSessionController::stepComplete()` validates a string `step_slug`, optional client score, required nonnegative `time_seconds`, and delegates to `VrSessionIntegrityService::step()`. |
| Device endpoint | `/api/v1/vr/headset/sessions/{session}/step-complete` resolves the device/user flow in `VrSessionController`, then uses the integrity service. Synthetic database tests call the same service with device ID; HTTP/device authentication remains covered separately by feature tests and hardware QA. |
| Accepted evidence | The service locks the session, verifies owner/device, writable status, live scene membership and the session's frozen rule. Duplicate accepted steps reuse the first completion; the client cannot overwrite its first telemetry by retrying. `acceptedEvidence()` deduplicates IDs and excludes incomplete/foreign rows. |
| Finalization | `finish()` locks the same session, refuses missing required steps, stores verification facts and makes repeat finish return those facts. Final evidence mutations are rejected. VR official score remains NULL with `unavailable_no_validated_server_scoring_rule`; no zero-to-100 fallback. |
| Source-action mapping | PHVR-002B tests bind all 67 required slugs to intended shipped-client actions. Client action ledger, scene store and order checks are useful against ordinary bugs but can be modified by an attacker. |
| Assessment | `AssessmentService` scores against captured question/options and protects ownership at API delivery/submission, repeat submit and immutable final results. This does not prove who physically answered, prevent external help or establish VR-action authenticity. |

## Threat scenarios

| Threat | Attacker capability / example | What currently stops it | Remaining exposure / interpretation |
|---|---|---|---|
| Normal browser error | Double-click, lag, retry, stale store, out-of-order callbacks | Client dedup, server row locks, start idempotency, snapshot validation and final-state rejection | Offline UI can still diverge; physical E2E remains open. Treat acknowledgement from backend as accepted state. |
| Modified client | Authenticated learner uses DevTools, script or custom HTTP client to bypass 3D UI | Owner, session state and known-rule checks still apply | **Can directly submit every valid step_slug without the corresponding physical/3D action.** Accepted evidence is a validated client claim. |
| Replay | Repeat step/finish/start payload; replay in another session | Same-session dedup and immutable finish; owner/scene checks | A valid slug may be submitted to another eligible own active session; no single-use per-action challenge exists. |
| Request tampering | Change user/session/scene/slug, score, counts, duration | Controller validation, session ownership/device checks, frozen rule membership; backend score boundary | Client timing, metadata and apparent process operation remain forgeable. Rate limiting is not authenticity. |
| Sequence forgery | Skip preparation and post run/QC/record slugs in an allowed session | Frozen required-set membership and completion count | Server does not reconstruct the machine's ordered physical state. A set of valid slugs can be submitted in a fabricated sequence. |
| Evidence spoofing | Use dedicated endpoint directly or label generic telemetry as evidence | Generic labels cannot become accepted step rows | Dedicated claims themselves remain forgeable. 67 MATCH does not change this trust boundary. |
| Session hijack | Stolen bearer/device/handoff token, XSS or shared browser storage | Authentication, ownership, handoff expiry/used flag, device checks | An attacker holding a valid token acts as the account. `apiClient.ts` stores the bearer in localStorage, exposing it to same-origin malicious script. No proof of XSS exploit was attempted. |
| Handoff replay/race | Reuse or race the same handoff URL token | `WebxrHandoffController` hashes stored handoff tokens, expires after 120 seconds, checks `used_at`; `apiClient.ts` removes token query parameters | Source `exchange()` performs read/check/save without an explicit lock or atomic conditional consume. A concurrent exchange race is a **separate review item**, not tested or fixed here; do not call single-use consumption concurrency-proven. |
| Privileged/source compromise | Alter backend, database or authored rules before session capture | Session rule snapshot/hash, assessment snapshot and access controls constrain ordinary clients | Snapshot hash is a consistency check, not a defense against a privileged DB writer who changes both data and hash. Release signing/access governance is separate. |
| Denial or suspicious speed | Burst all slugs rapidly, fabricate low duration or repeated device changes | Rate limits and session-state rejection reduce abuse | Anomaly detection may flag review; client speed is not a valid automatic failure or misconduct decision. |

## Official assessment and research implications

Keep three distinct claims in analysis: **client-reported action**, **backend-accepted evidence**, and **backend-rule-verified completion**. The present system supports the latter two as database/authorization facts; it does not prove an actual physical gesture, continuous path movement or machine operation. No research publication or official assessment should silently describe accepted slug completion as tamper-proof learner behavior.

Do not change study instruments, scoring rules, passing grades or existing records to compensate. A future study protocol should state observation/identity conditions, device mode, scenario/rule version, connectivity and known authenticity limits. Where high-stakes performance observation is required, proportionate supervision or independent observation may be needed. Store anomalies separately from official results and require an approved review policy before drawing misconduct conclusions.

## Wave 2 options — proposal only

| Option | Benefit | Limit / cost |
|---|---|---|
| Server-issued, session/action-scoped one-time challenge | Binds request to account, scene/rule version, action and expiration; narrows cross-session replay | Malicious browser can request and redeem its own challenge without a real gesture. Requires atomic consumption and offline/retry policy. |
| Server-controlled prerequisite/state-transition contract | Rejects impossible order, invalid state and duplicate transitions; appropriate for machine preparation/run/QC | Client can still fabricate a plausible sequence; avoid inventing scientific process constraints. |
| Ordered event chain with monotonic sequence and nonce | Detects missing/reordered/duplicated events and supports audit/retry | Hashing client-generated events proves chain consistency, not action authenticity. Server must anchor/validate transitions. |
| Smart-object state validation | Ties evidence to approved object identity and permitted state changes | Future runtime dependency; only server-derived state is authoritative. No Smart Object implementation in Wave 0. |
| Signed/hashed interaction envelope | Binds fields and detects post-signing changes | A signing secret shipped in JavaScript can be extracted. Server signatures attest server authorization/receipt, not physical behavior; do not market this as browser attestation. |
| Secondary anomaly signals | Highlights implausible timings, repeated sessions or inconsistent events for review | False positives, privacy implications and offline behavior; never sole official score or automatic sanction. |

**Recommended proportionate sequence:** retain present integrity controls; first specify authoritative transition contracts and semantic evidence IDs/versioning; then add session-scoped challenges and atomic replay protection with retry/resume behavior; add review-only anomalies if justified. Separate a client action claim from a server-derived machine state. Validate the proposal on the Golden Simulation before scene migration. Browser-side actions cannot be made absolutely tamper-proof; the level of assurance and remaining assumptions must be explicit.

Wave 0 changes no evidence API or scoring policy. Physical-device execution, penetration testing, handoff atomic-consume review and deployment-token hardening remain separate gates.
