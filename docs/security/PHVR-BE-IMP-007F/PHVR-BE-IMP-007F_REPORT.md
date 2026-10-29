# PHVR-BE-IMP-007F — alternate issuance and safe bearer logout

PM mandate26 October2026 Asia/Jakarta, followed by explicit limited historical-test amendment approval. Agent F limited implementer; Agent A independent read-only reviewer. **Status: IMPLEMENTED_OFFLINE_READY_FOR_SECURITY_REVIEW.** Three permitted product changes,26 new tests and the one separately authorized historical test method are complete. Final full suite437 tests4208 assertions passes;44 inherited deprecations remain. Initial five failures and original PARTIAL review are preserved. No test skipped or waived. No007F commit, remote, staging or production action; source/release approval remains UNKNOWN/NO-GO.

## Verified source and local recovery checkpoint

Original Q remains clean at commit `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`, tree `1d35701ed0382c2008f2351dab5e28a80e9e5dad`. The four PM-pinned006F source/test SHA256 values were reproduced; Agent A's original/addendum bytes and original per-run hashes/JUnit were verified. All seven task docs matched the006F Owner ZIP manifest; no foreign staged/untracked source was present.

Under this ticket's explicit permission, F made exactly one clean **local006F** checkpoint:

- Commit `7ae0116934636f0c3d16df247d1fa531435c0841`
- Tree `d8a749f3a55a5b67bfec44ae3676a1dbe3af3178`
- Parent Q `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`
- Checkout `E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-006f-auth`, branch `codex/phvr-be-imp-006f-auth`; remains clean.

Four source/test blob bytes exactly match review. Git normalized only two CRLF task documents (route report/test receipts) to LF in its index; no006F working document or source bytes were edited. `006F-CHECKPOINT.json` records staged blob IDs, SHA256 and this normalization. No signing credential was accessed; no hooks/config/remote modified.

New checkout `E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-007f-issuers`, branch `codex/phvr-be-imp-007f-issuers`, starts at that checkpoint. Its HEAD/tree still identify the006F base; the **uncommitted007F patch** is identified by SOURCE.patch and CODE-MANIFEST.json, not by HEAD alone. No remote is configured/used. This checkpoint does not approve Q's source custody, private destination or recovery process. R07 remains BLOCKED.

## Exact implementation and before/after blobs

| Leased product path |006F Git blob |007F working-content Git blob |
|---|---|---|
| `app/Services/AuthService.php` |`809d9525ff9ce58ce2f788563d612ad0a0c6e4c4` |`b45acc19863d67749ae586319bf2e590ec985077` |
| `app/Http/Controllers/Api/V1/Auth/WebxrHandoffController.php` |`db4fca5b76696f0513f8ef77b702d41a2d4e100c` |`b76db7a74bc405743e1e33bc681abc19392509ae` |
| `routes/api.php` |`4a83a1285978367cc5a0de31a844ca484c1ca04e` |`b6d4b1ed7c6161a84589f864fbcfa152b54b2bbd` |

New test `tests/Feature/Security/PhvrBeImp007fIssuerAndLogoutTest.php`: blob `9d0bf7e8a82cb3bc898f7a615502fd97b46a7c62`. Separately approved006F historical test method amendment changes its file SHA256 from `39889c5413b5adcd154798a8db65ca8f44441c0792fecd148c71765aa6f426f0` to `83fe16847337469e17ec0d065fed1f3f7257ae97d599b27e6fdb0fd645983dcd`; byte comparison proves prefix/suffix and every other method/fixture unchanged. These after IDs are hashes of working bytes, not a committed tree. Full before/after hashes are in CODE-MANIFEST.json, AMENDMENT-RECEIPT.json and per-run receipts. Three product bytes and007F test bytes did not change during amendment.

Google existing-user eligibility is checked before google_id/avatar update, then persisted eligibility re-read before createToken; password login and provider request/interpretation remain unchanged. Denied Google response reuses generic `Invalid Google token.`422 without account details. New-user creation/default policy is unchanged.

Handoff exchange now resolves user and checks ACTIVE before used_at or bearer insertion. Non-ACTIVE/missing user returns generic existing invalid-ticket422. Existing used/expiry handling, active success envelope, TTL, grant and create-token semantics remain. This does **not** make consume/issuance atomic.

Logout uses route-local `withoutMiddleware(EnsureActiveApiAccount::class)`. Sanctum remains mandatory; existing AuthController/AuthService logout still deletes only current bearer. Body-supplied other user/token IDs cannot select a deletion target. All126 other Sanctum route records retain ACTIVE and their original roles/throttles.289 declared routes have identical URI/method/action/middleware lists; logout alone has an exclusion. Actual resolved pipeline is captured, rather than inferring exemption from gatherMiddleware alone. Binding priority is unchanged.

## Actual execution, including failures

| Run | Tests / assertions | Result |
|---|---|---|
| Fresh frozen006F baseline in007F |411 /3881 |0 failures/errors/skips,44 inherited deprecations, exit0 |
| Initial new RED attempt |25 /89 |20 failures, exit1; Google branch blocked500 by unavailable Guzzle transport, not accepted as Google defect proof |
| Corrected test transport, unmodified006F RED |26 /105 |17 failures, exit1:6 Google eligibility,6 handoff eligibility/missing-user,5 inactive logout |
|007F focused GREEN |26 /287 |0 failures/errors/skips, exit0 |
|007F initial full existing+new |437 /4008 |**5 failures**,0 errors/skips,44 inherited deprecations, exit1; retained RED |
| After approved amendment:006F+007F security |49 /775 |0 failures/errors/skips/deprecations, exit0 |
| After approved amendment:full suite |437 /4208 |0 failures/errors/skips,44 inherited deprecations, exit0 |
| Syntax / scope / route |5 PHP files |Lint PASS, diff whitespace PASS;381 selected pre-existing files byte-identical; exact one-method exception verified separately; ACTIVE guard unchanged |

The initial five failures were all `PhvrBeImp006fSecureAuthTest::test_disabling_account_rejects_existing_bearer_before_protected_actions`, datasets pending/suspended/inactive/unknown/case mismatch, old line161. The historical loop included logout among403 business actions while007F requires200 revocation. These were **not baseline failures**, and initial later assertions did not execute. After explicit PM approval, logout was moved last; all seven business403/state/token-count checks now execute before logout. The method asserts exact200, token ID missing/findToken null/count0, me reuse401, then synthetic ACTIVE reactivation followed by me/logout reuse401 and unchanged state. Unchanged007F tests retain own-other-device and foreign-user token invariants. No simple mid-loop status substitution or test weakening was used.

Agent A's original AGENT-A-SECURITY-REVIEW.json retains its honest **PARTIAL** disposition for the initial full run. The subsequent AGENT-A-SECURITY-REVIEW-ADDENDUM.json separately reviews the authorized method delta, unchanged product/007F test/guard bytes and successful final run hashes. Runtime results remain **REPORTED by F**, not independently rerun by A. No source bypass or failing test was waived. Static approval is limited; concurrency, OAuth and source-custody gates remain open.

All executions use PHP8.2.12/Laravel12.53.0/Sanctum4.3.1/PHPUnit11.5.55 already present locally. Composer lock/config/vendor/test guard remain unchanged. Vendor is reused through a read-only junction; project autoload is rebound/checked in007F. Runner clears inherited environment and uses only SQLite `:memory:` with array mail/cache/session, null logs and disabled URL/socket/mail/process network transports. Laravel TestDatabaseGuard and preventStrayRequests remain active. Initial Google fake failure was repaired only in the new test's transport, with a throwing fallback and explicit stray-URL rejection case. No cURL/network enabled or provider called.

Missing-user handoff is covered both by real FK-cascade deletion and an explicitly labeled orphan fault fixture under deferred constraints inside the rollback-only synthetic SQLite transaction. It does not represent a real database migration/state or prove MySQL behavior. No real learner records, credentials, .env, private source history, vendor package or database export enters the deliverables.

## Behavior, evidence and unchanged authority

`BEHAVIOR-AND-LIMITS.md` contains the endpoint matrix and exact denied/success response shapes. Tests cover Google email/subject match, ACTIVE/new synthetic provider paths, provider rejection, ticket valid/expired/reused/missing/user missing, status change before exchange, current-bearer inactive logout, reuse401, missing/invalid401, other own/foreign token preservation, and business denial. Synthetic Google200 is not third-party identity acceptance. Negative response bodies contain no user details; Google/handoff rejected requests preserve all table state, logout preserves non-token business state while intentionally revoking one token.

No creation of mastery, evidence, official score, progression grant or CPL attainment. Existing13 canonical production scenes/67 step definitions, assessment and OBE source/tests remain identical. R03 denial/Resume is unchanged. Flutter/WebXR/Admin product code and old Play/VPS sources were not modified or contacted.

## Approved amendment and remaining gates

PM explicitly approved only `tests/Feature/Security/PhvrBeImp006fSecureAuthTest.php`, method `test_disabling_account_rejects_existing_bearer_before_protected_actions`, in007F. The implemented amendment follows all nine conditions, including preserved business denials/state, actual revocation and401 after reactivation. Every byte outside that method is unchanged. Original006F checkout/commit and five-failure logs remain intact; pre-amendment metadata/report are retained under external pre-amendment/. This closes the contradictory historical test gate for this local candidate, not any broader security or release gate.

R01 handoff read/check/write races, consume-once, expiry races, parent binding and MySQL concurrency remain OPEN for008F. R02 broader identity/registration/Google audience/issuer/email verification and device/browser lifecycle remain OPEN. R13 cross-device family revocation/reactivation remains OPEN for009F; safe current-bearer logout narrows only one defect. R07 custody/PRIVATE destination/restore UNKNOWN; R03 UNKNOWN/CONFLICT; reset/client403/OBE academic mapping separate; BE001/006/FAC HOLD; R14 RED. No008F/009F work, network login, MySQL, staging, release, APK/Play or deployment started.

Files changed: three leased product files, one new test, one expressly authorized historical test method and task-only docs/external receipts. Build/test result: combined security49 PASS/775 assertions; full437 PASS/4208 assertions,0 failures/errors/skips,44 inherited deprecations. Risk: listed security/source gates remain open. Rollback: leave007F uncommitted/unmerged and preserve evidence; no production state to revert. Do not reset/clean original Q,006F or canonical or run database rollback. `REPRODUCE-AND-ROLLBACK.md` gives the safe local context.

PHVR-BE-IMP-007F_READY_FOR_PM_REVIEW
