# PHVR-BE-IMP-006F — secure auth vertical slice

26 October 2026, Asia/Jakarta. Agent F implements only the PM-leased local experiment; Agent A independently reviews security/source. **IMPLEMENTED_OFFLINE_READY_FOR_SECURITY_REVIEW**. This is a tested candidate patch, not Q source acceptance, secure staging approval or release GO. R07 BLOCKED and global release NO-GO remain.

## Actual code delivered

New worktree `E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-006f-auth`, branch `codex/phvr-be-imp-006f-auth`, pinned base Q `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`, tree `1d35701ed0382c2008f2351dab5e28a80e9e5dad`. Original Q `E:/PharmVR-QA/PHVR-QA-BE-005/source` stayed clean at that commit. Q's separate ancestry/custody limitation remains; no canonical/D worktree was used or replaced.

Exactly three product paths:

1. `app/Services/AuthService.php`: existing password login now requires exact ACTIVE after credential verification, before token creation. Non-ACTIVE, wrong password and unknown account share existing422 message/errors; no new token on those failed attempts.
2. `routes/api.php`: class-reference ACTIVE guard added after existing `auth:sanctum` on the one existing protected v1 group.127 route records covered, including nested Admin API role guards.31 API route records outside this group remain unchanged. No route URI, method, controller, throttle, bootstrap or web Admin change.
3. New `app/Http/Middleware/EnsureActiveApiAccount.php`: checks persisted account via `fresh()->isActive()` and fails closed on missing/non-ACTIVE persisted account. Missing authenticated principal uses existing401 exception handling. Inactive403 reuses standardized API error and existing Admin message. Preserves original principal/current token for logout; no new log, role, score, grant or evidence writes.

New executable test file: `tests/Feature/Security/PhvrBeImp006fSecureAuthTest.php` (23 cases including data-provider cases). Other new candidate files are task docs only. Product/test source stays **uncommitted** for review, with exact patch and SHA256 manifest; no push/merge/fetch/import/backup/deployment performed. Worktree/branch administrative creation was expressly authorized. No fourth product file changed.

## Reproduced tests and failures retained

| Execution | Result |
|---|---|
| Actual untouched-Q baseline |388 tests,3433 assertions,0 failures/errors/skips,44 PHPUnit deprecations; exit0 |
| Initial new-suite RED |20 tests,116 assertions,13 failures; two newly-written test assumptions were incorrect (Retry-After and total-vs-canonical scene count) |
| Corrected RED, product still untouched Q |20 tests,121 assertions,11 failures; non-ACTIVE credential/token use exposed |
| Initial patched focused GREEN |20 tests,411 assertions; exit0 |
| First full patched suite |408 tests,2919 assertions,81 failures+9 errors; exit2. Not a baseline failure and not hidden |
| Persisted-status focused/full |22 tests421 assertions and410 tests3854 assertions; both exit0 |
| Final focused suite, including bound-resource case |23 tests,448 assertions,0 failures/errors/skips; exit0 |
| Final complete suite |411 tests,3881 assertions,0 failures/errors/skips,44 existing deprecations; exit0 |
| Syntax / authorization / preservation |4 PHP files lint clean;289 route records compared,127 guard additions only;381 selected pre-existing files unchanged |

The first full failure exposed a real guard compatibility issue: Q factory/create returns a principal without the DB-default status hydrated. The final middleware consults persisted status, also denying a stale ACTIVE session principal after database suspension or deletion. Only the leased middleware and new tests changed to fix this. No old tests, factories, User model, seeders or migrations were modified or skipped. Baseline assertions3433 + new448 = final3881. Deprecations are reported, not claimed absent. Final focused/full receipts bind all four source hashes before/after execution (stable, not a claim of OS-level atomic locking).

Evidence commands, exits and logs reside at `E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-006F/`. See `TEST-RECEIPTS.json`, `LINT-RECEIPT.json`, `CODE-MANIFEST.json`, `SOURCE.patch`, `baseline-source.json`, `final-frozen-source.json`, `READONLY-FREEZE.json`, route receipts and sanitized response fixtures. SOURCE.patch SHA256: `9874dd36feb2e0e568a8eed485ff756e70a3e4ed164ad202588a89587f87027e`. Early bootstrap/readability failures happened before test execution and remain recorded. No historical QA test result substituted for these runs.

Runtime: PHP8.2.12, Laravel12.53.0, Sanctum4.3.1, PHPUnit11.5.55. Composer lock SHA256 `62dcd7ea41aa3d506d66a28cface3eb1ec56b3bf09aa316cfec2920e9254ec76`. Existing vendor reused read-only via junction, no dependency installation. Test-only bootstrap adapter rebinds Composer project maps to the new worktree and verifies class origins. Original fail-closed TestDatabaseGuard and Http::preventStrayRequests remain. Runner clears inherited environment, loads SQLite only, blocks URL/socket/mail/process networking paths, and uses synthetic array mail/cache/session and null logs. Test migrations use only SQLite `:memory:`. No MySQL, live mail, HTTP auth, VPS or real account.

## Negative cases and client contract

Verified actual Laravel request dispatch: ACTIVE login→me/profile/current→logout→revoked denial; PENDING/SUSPENDED/INACTIVE plus unknown/case mismatch; wrong password/unknown email/missing fields; valid bearer disabled mid-session on8 protected endpoints; stale/deleted session principals; missing/invalid/revoked/expired bearer; Admin/superadmin/instructor/student role decisions; existing10/min throttle; two clients with distinct tokens and one-token logout. Reviewer follow-up adds own/foreign inert session bindings on events/step-complete/finish/interrupt:403 with no mutation; missing session ID404 before guard, also no mutation. No claim of denial before every database read. Denied business requests preserve all synthetic non-token tables (in-memory digests only), including evidence/session/score/audit state; logging spies observe no calls in tested login/denial paths. Sanctum's last_used_at token metadata is explicitly excluded from the no-business-mutation claim.

`AUTH-CONTRACT-v0.2.md` provides the B/C integration table and exact observed200/401/403/422/429 schemas. REL003B Flutter source was read at `eeae2f4ea53443877b3cdcbf274e23b9e46ae866`; no Flutter/WebXR source or runtime changed. Existing client understands422/errors and generic403/message, but403 does not automatically expire its local session. Inactive logout returns403, so local sign-out can occur without confirmed remote revocation. This is disclosed, not presented as completed Flutter E2E.

## Security boundaries and remaining gates

| Gate / limitation | Status / responsible follow-up |
|---|---|
| Independent security/source review |Agent A:STATIC_PASS_WITH_LIMITATIONS on scoped patch; read-only review, not independently executed tests. Original receipt plus final-test addendum bind exact reviewed hashes; F does not self-sign |
| Q custody / PRIVATE destination / recovery |UNKNOWN / unapproved; Owner or official custodian, with separate consent and restore evidence. No new remote operation |
| Alternate token issuers |Google login and public handoff exchange still can mint non-ACTIVE bearer; guarded use is403. Register uses existing defaultACTIVE. Separate API ticket |
| Token lifecycle |Existing wildcard abilities,30-day global expiry, current-token logout; no family revocation. Old unexpired tokens may work after reactivation; in-flight status-change atomicity not solved |
| R03 Start/Resume / handoff |UNKNOWN/CONFLICT; atomic exchange, parent binding, denial precedence, idempotency and MySQL concurrency remain separate |
| Password reset |Existing broker errors/route/delivery/rate-limit/logging risks and swallowed client errors remain OPEN; proposed typed outcomes only |
| Scenes / assessment / OBE |13 canonical scenes/67 step definitions preserved; all existing assessment/VR tests pass. No mastery/score/evidence acceptance or CPL attainment authorized; academic mapping still OPEN |
| Staging / integration |BE001/006 authenticated QA, FAC Hygiene/Gowning, MySQL migrations/restore, B/C/E E2E, official HTTPS origins, Quest/Android/Play signing remain HOLD; R14 capacity RED |

Public/device-token/headset/AI routes outside the Sanctum group are explicitly enumerated, not silently certified. No staging origins guessed. Old VPS/Play facts do not prove current code equivalence. Next PM decision after review is a separately scoped API ticket for atomic handoff, denial precedence and family revocation/concurrency, while Owner resolves custody/recovery. None begins here.

Files changed: three product files, one new test, task-only docs and sanitized external artifacts. Build/test result: actual final411 PASS,3881 assertions,44 pre-existing deprecations; no E2E/device/build claim. Risk: limited auth gate only, source/custody and above security/release blockers remain. Rollback: leave disposable worktree unmerged; no production state to revert. Preserve receipts; do not reset/clean original sources or run migration rollback. Detailed reproduction and disposal cautions are in `REPRODUCE-AND-ROLLBACK.md`.

PHVR-BE-IMP-006F_READY_FOR_PM_REVIEW
