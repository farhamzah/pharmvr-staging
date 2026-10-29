# PHVR-BE-IMP-008F transaction and API contract

This is a local candidate based on Q, not an accepted release source. Only exchange() and its QueryException import changed. create(), target-path normalization, 120-second TTL and URL/query policy are byte-identical. The existing public exchange route remains POST /api/v1/auth/webxr/exchange with api + throttle:20,1; no auth/group/role changes. All 289 routes and ordered resolved/excluded middleware match the007F receipt exactly.

## Transaction and database assumptions

1. Validate required string handoff_token, then SHA256 it. Begin transaction on WebxrHandoffToken's actual Eloquent connection. No credential or remote lookup.
2. Select the unique token_hash row FOR UPDATE, check existence, used_at and expiry inside the transaction.
3. Select the related persisted User FOR UPDATE, load existing profile/preferences and require isActive(). The user lock prevents a concurrent persisted status update from overtaking issuance on a transactional locking engine. No implicit role changes.
4. Capture a fresh consumption time after possible lock waits. Conditional UPDATE requires the same primary key, ticket hash, user_id, NULL used_at and expires_at > consumption time. Only exactly one affected row permits minting. Zero rows returns existing used/expired/invalid422 category. No application-global lock.
5. Create the existing webxr-session Sanctum bearer on the user's token relationship. Throw if an Eloquent insert cancellation returned an unsaved token. Both consumption and insertion roll back on an exception inside the transaction; successful response is returned only after transaction completion.
6. PDOException (including its QueryException and Laravel DeadlockException subclasses) escapes through the existing500 error pipeline after replacement with a binding-free QueryException. Original SQL, driver message and previous exception chain are deliberately omitted: the default logger/debug renderer can expose them. No exception is converted to success or silently ignored. Detailed SQL diagnostics are unavailable from this exchange error; a future approved privacy-safe observability design is separate. This catch covers this exception hierarchy, not arbitrary application exceptions.

Source schema: database/migrations/2026_05_17_000001_create_webxr_handoff_tokens_table.php declares primary id, unique token_hash(64), FK user_id -> users with cascade delete, expires_at, nullable used_at, and user/expiry plus used_at indexes. database/migrations/2026_03_10_073956_create_personal_access_tokens_table.php declares primary id, polymorphic tokenable columns/index, unique token(64), abilities and expiry; tokenable has no user FK. User, ticket and installed Sanctum model use the existing default connection; related token model inherits the parent's connection when unset. No schema/model/dependency change is needed for this candidate.

MySQL/MariaDB configuration has engine=null, and migrations do not explicitly select InnoDB. Actual installed table engines, indexes, FK enforcement, isolation and connection setup are UNKNOWN. Acceptance on a future target requires all relevant tables to be transactional (InnoDB), ticket unique constraint present, models using the same physical transaction connection, and independent two-connection verification. SQLite does not implement SELECT FOR UPDATE row locks; no assertion here certifies native MySQL contention.

On InnoDB under those assumptions, request A locks ticket T, conditionally consumes T and inserts token in one transaction. Request B for T waits and then reads committed used_at, so it cannot mint. If A fails before commit, rollback restores availability. A different ticket is not consumed; tickets for the same user can briefly serialize on the eligibility lock. Deadlocks/lock timeouts may fail a request through the existing error pipeline; this code adds no automatic retry. A committed exchange followed by lost HTTP response or uncertain commit acknowledgment remains OPEN: never return/reissue an old bearer, never imply client retry is idempotent.

Expiry uses the existing application clock and timestamp storage precision. A fresh timestamp is captured immediately before conditional consumption after locks, with strict expires_at > now. Exact boundary is denied. This is a consumption-time gate, not a promise that the ticket remains unexpired until network delivery. Clock synchronization and actual database behavior remain target acceptance gates. Suspension committed before the user lock is read is denied; suspension waiting behind a successful exchange does not retroactively revoke that bearer. Subsequent API active guard remains, and token-family policy is separate.

## Observed contract comparison

Request: JSON {"handoff_token":"<synthetic ticket>"}; extra user_id cannot choose bearer owner. Request examples use placeholders only; no issued bearer is distributed.

| Condition |007F ->008F HTTP/body | Evidence |
|---|---|---|
| ACTIVE, valid unused ticket |200 unchanged success/message/data.token/token_type=Bearer/user; meta/errors retain ApiResponse contract | new valid/replay test; inherited WebxrHandoffTest |
| Unknown ticket |422, success=false, message="Invalid WebXR handoff token.", data/meta/errors=null | denied_ticket_categories |
| Existing used ticket |422, message="WebXR handoff token has already been used."; same error envelope | denied_ticket_categories, replay, stale used |
| Expired ticket |422, message="WebXR handoff token has expired."; same envelope | denied_ticket_categories, expiry after lookup, stale expiry |
| Pending/suspended/inactive or missing user |422 generic invalid; no consume/no bearer | new inactive/deleted tests plus inherited007F orphan test |
| Missing/array/empty field |422 existing validation envelope with errors.handoff_token | malformed_input |
| Token insertion exception |500 existing Internal Server Error envelope; now ticket/token writes roll back | issuance_failure modes creating/created |
| Cancelled insertion | Previously could report200 without persisted token; now500 and rollback | issuance_failure cancelled |
| QueryException in debug/log pipeline |500 remains; raw SQL/driver details replaced by fixed non-sensitive message | database_exception privacy test |
| PDOException/DeadlockException class diagnostics |500 remains; same sanitization covers these classes | three-case synthetic privacy provider; no native deadlock simulation |

Success bearer abilities remain the existing ['*']; this ticket does not narrow scopes or certify OAuth. Token expiry/default Sanctum policy, me/profile, own-current-token logout, role checks, password/Google paths and inactive business denial are inherited unchanged. The full suite exercises006F/007F; no client or official E2E is claimed. No new401/403 is introduced on this public exchange endpoint. Parent-session binding, redirect policy, R03 START/RESUME, response-loss recovery and family revocation remain OPEN.

## SQLite versus MySQL evidence

| Gate | Offline result | Native MySQL result |
|---|---|---|
| HTTP-kernel dispatch and existing envelopes | PASS | NOT TESTED |
| Atomic rollback on pre-insert/post-insert exception or cancelled insert | PASS, SQLite transaction/savepoint | NOT TESTED |
| Sequential replay/different tickets/foreign token invariants | PASS | NOT TESTED |
| Stale used/expiry/owner predicate rejection | PASS, deterministic same-connection fault injection only | NOT TESTED |
| User status before exchange; expiry after synthetic lookup delay | PASS | NOT TESTED |
| Actual simultaneous ticket requests, status update, deadlock/commit failure | NOT TESTED | NOT TESTED |
| Independent physical connections / installed InnoDB and constraints | Not applicable | NOT TESTED; separate approval required |

The original RED baseline has nine failures: no nested transaction; rollback failures before and after token insertion; cancelled insertion accepted; sensitive DB diagnostics; expiry after delay; stale used/expiry/owner acceptance. The same18 cases passed after the first patch. Review added two PDO exception-class privacy cases: privacy-red has3 cases/12 assertions/2 failures; the final20-case suite passes. Removing transaction breaks the transaction-level and rollback oracles; committing consumption before insertion breaks rollback; removing conditional guards breaks stale-state oracles; using a foreign owner breaks tokenable_id assertions. Row-lock removal alone cannot be detected by SQLite and is reviewed statically, not claimed as runtime-tested. No native race proxy is presented as MySQL evidence.

RefreshDatabase owns an outer rollback-only transaction; these tests exercise nested transaction/savepoint behavior. They do not certify top-level physical commit, disconnect outcomes, actual deadlock/SQLSTATE40001 handling or recovery. Privacy provider PDOException/DeadlockException instances deliberately use code0 and synthetic non-concurrency messages: they test class sanitization only. No claim that simulated SQLite deadlocks roll back like InnoDB is made. A008-02's overly broad rollback comment was removed; commit uncertainty remains explicitly OPEN.
