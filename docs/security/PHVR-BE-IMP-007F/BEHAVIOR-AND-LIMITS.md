# PHVR-BE-IMP-007F — observed behavior and open policy

This contract describes a disposable local candidate over reviewed006F. No live origin, Google identity, staging, MySQL, release, clinical content or academic attainment is certified. All runtime evidence is synthetic through the Laravel HTTP kernel.

| Path / condition | Before007F | Candidate007F | Evidence |
|---|---|---|---|
| POST `/api/v1/auth/login`, ACTIVE correct credentials |200, existing user/token envelope |Unchanged |411 baseline; old login tests remain |
| Password login unknown/wrong/non-ACTIVE |Generic422/no new token |Unchanged |Frozen006F tests; source diff excludes login body |
| POST `/api/v1/auth/google`, existing non-ACTIVE email or subject match |Could update google_id/avatar and issue token |422 existing generic `Invalid Google token.` validation envelope, before user update and issuance |New Google negative cases; entire synthetic table-state hashes equal after denial |
| Google existing ACTIVE / newly created user, fake tokeninfo200 |Existing update/create and bearer path |Preserved with eligibility check before update and fresh persisted check before bearer |Two positive synthetic cases, real Laravel dispatch; **not OAuth identity acceptance** |
| Google fake provider400 |422 `errors.google_token` |Unchanged, zero table mutation |Provider-rejection test |
| POST `/api/v1/auth/webxr/exchange`, valid ticket ACTIVE user |Consume used_at then issue bearer |Eligibility read first, then existing consume/issue behavior |Active sequential exchange and second-use422 test |
| Valid handoff, user becomes PENDING/SUSPENDED/INACTIVE/unknown |Could consume and mint |Generic422 full ApiResponse, ticket remains unused, zero token/user/business writes |Five data-provider cases |
| Handoff user cannot resolve |Consumed ticket before firstOrFail404 in orphan fault state |Generic422 before ticket consumption |Rollback-only SQLite orphan fault fixture; no production orphan claim |
| Deleted user with normal FK cascade |Ticket deleted, invalid ticket422 |Unchanged |Separate normal-deletion case |
| Expired/reused/missing ticket or missing input |Existing422 messages/validation |Unchanged |Sequential and invalid-input cases; no durable consume-once proof |
| POST `/api/v1/auth/logout`, ACTIVE or non-ACTIVE valid bearer |Non-ACTIVE403 left token |200 standard logout success; only current bearer deleted; reuse401 |Five inactive datasets, two own client tokens plus another user's token; supplied arbitrary user_id/token_id ignored |
| Logout missing/invalid bearer |401 |401, no token deletion |Snapshot equality test |
| Other guarded business endpoints |ACTIVE guard + existing roles/throttles |Unchanged: non-ACTIVE403 where route reaches guard |New me/profile/VR current/start negatives; route inventory126 guard-preserved records |

Exact changed denial envelopes:

```json
{"success":false,"message":"Invalid Google token.","errors":{"google_token":["Invalid Google token."]}}
```

```json
{"success":false,"message":"Invalid WebXR handoff token.","data":null,"meta":null,"errors":null}
```

Inactive bearer logout now returns the existing safe200 shape:

```json
{"success":true,"message":"Logged out successfully","data":null,"meta":null,"errors":null}
```

No disabled account's email/status/google_id/avatar/user resource is returned in denied bodies. Login/Google credential timing equality is not claimed. The fake provider uses only `.invalid` identities and synthetic subjects; issued synthetic bearer values are removed before receipt serialization. No new origin is proposed.

## Scope of negative and positive evidence

`PhvrBeImp007fIssuerAndLogoutTest.php` adds26 cases. State snapshots hash all SQLite table rows in memory and compare before/after; no rows or table digests are exported. Google/handoff denial cases include token tables. Authenticated logout/business cases exclude token metadata from business-state equality because Sanctum can update last_used_at and logout intentionally deletes one bearer. Own second-device token and another user's token must remain. No scene unlock, accepted evidence, score or OBE attainment is created. Existing13-scene/67-step definition test remains unchanged.

Initial Google tests failed500 before reaching the intended branch because the offline PHP profile disables every default Guzzle transport. New test-local Factory supplies a throwing terminal transport; Laravel's ordinary Http::fake middleware handles only synthetic tokeninfo matches. preventStrayRequests is explicitly retained true, with a new unfaked-URL rejection test. cURL/URL streams are **not enabled**. This does not weaken the application verifier or manufacture an external OAuth proof.

The missing-user branch uses an explicitly labeled fault fixture: inside RefreshDatabase's rollback-only SQLite memory transaction, FK validation is deferred to construct an otherwise unreachable orphan ticket. Ordinary deletion cascade is tested separately. No schema/migration/config files changed; no real invalid database state is created. This test proves the controller denial branch, not real production orphan frequency or migration safety.

## Open risks, not repaired or certified

- OAuth tokeninfo audience/issuer/email-verification trust is still unapproved. Existing payload interpretation and verification call are preserved; no client ID/audience is invented. Synthetic200 only exercises that existing branch.
- Google eligibility re-read before minting is not an atomic account lock. A status change can race between the first check, existing profile update, last check and createToken. No claim of zero mutation under concurrent suspension.
- Handoff still reads ticket, checks used/expiry, reads user, writes used_at and creates bearer without a transaction/atomic conditional consume. Status/expiry can change between checks and writes; concurrent exchange can still race.008F requires separate policy and disposable MySQL harness. No TTL, grant, parent binding, retry or idempotency changes here.
- Logout revokes only the authenticated current bearer. Other device/family tokens remain; subsequent reactivation can make still-valid tokens usable.009F family policy remains OPEN. Browser cookie/CSRF/logout lifecycle and device-token routes are not certified by bearer tests.
- Binding-before-ACTIVE priority is unchanged: missing bound ID can404 before guard; matched inactive session403. No blanket denial-before-all-reads claim.
- Reset password, registration defaultACTIVE, client403 lifecycle, R03 denial/Resume, R07 custody/private destination/restore, BE001/006/FAC, staging origins, Play/Quest and R14RED remain OPEN/HOLD. Academic CPL→CPMK→Sub-CPMK mapping/attainment authority is unchanged.

## Historical conflict and approved amendment

Frozen006F test `test_disabling_account_rejects_existing_bearer_before_protected_actions` includes logout in an eight-route403 loop. Its five status datasets contradict007F's expressly required inactive logout200. The actual full run reports437 tests,4008 assertions,5 failures,0 errors/skips and44 inherited deprecations. These are new policy-expectation conflicts, **not baseline failures**. No test was skipped, removed or relaxed.

PM explicitly approved the exact one-file/one-method amendment in the **007F** checkout: `tests/Feature/Security/PhvrBeImp006fSecureAuthTest.php`, `test_disabling_account_rejects_existing_bearer_before_protected_actions` only. Logout is now after the business-denial loop; every business403/state-preservation assertion remains. New assertions require exact logout200, current token ID absent from storage, findToken null/count0 and reuse401. After an explicit synthetic ACTIVE reactivation, me/logout reuse must still401 and token count remain0. Other-device and foreign-user token protection stays covered by unchanged007F tests. Byte comparison proves all content outside this method unchanged; original006F checkpoint and initial five-failure logs remain intact. Final full suite:437 tests4208 assertions,0 failures/errors/skips,44 inherited deprecations; combined security suites49 tests775 assertions,0 failures/errors/skips/deprecations.
