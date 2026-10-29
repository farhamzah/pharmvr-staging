# PHVR-W0-001 MySQL disposable acceptance

**PASS for the W0 migration and service-level concurrency acceptance listed below.** This is actual MySQL testing, not an inference from SQLite. No production/staging/development database, user dump or real PharmVR credential was used. The final reviewed run is `evidence/mysql-final-verified/mysql-acceptance.json`, console `evidence/mysql-final-verified-console.log` in the review package.

## Exact environment and isolation

- Docker Engine 28.3.2, Linux Docker Desktop; MySQL **8.4.11**, InnoDB, session isolation **REPEATABLE-READ**.
- Official image pinned to `mysql@sha256:0744ee5ef89ce6ccfa13de3e579fe6b9e27f93dd70da9c06d2c908b1b193fb8d`.
- Fresh container `d93675d15f010d8a2ab1baa2c9070a0b3e98347069f79105c96386c627b77e90`; dedicated network `fb4e8e1ee9e4776b4e9e4beac8957b4b32cda191a003ee7d8c14cb04b97afd4e` with exactly that container and inter-container communication disabled.
- Localhost binding `127.0.0.1:63877`; schema `phvr_w0_testing_1b21a049763b8581`; server UUID `346a7944-b89b-11f1-858c-ca03c9e9cbf0`; hostname `phvr-w0-1b21a049763b8581`.
- `/var/lib/mysql` is tmpfs (1 GiB), no host data mounts; new synthetic restricted account and random credentials generated in memory. Root credential never used by PHP. Credentials are not archived.
- Before DDL: Docker labels/network/mounts/binding verified, server identity matched, MySQL 8+ confirmed and schema empty. A per-run marker is required before Laravel boots. Later processes recheck marker and server UUID. SQLite guard is unchanged.
- Cleanup succeeded for the exact newly created container and network; temporary database no longer exists. No broad prune/reset/remove command was used.

Exact invocation (from isolated Laravel worktree):

```powershell
python tools/disposable-mysql/run.py --evidence ../phvr-w0-001-review/evidence/mysql-final-verified --php C:/xampp/php/php.exe
```

Docker commands are archived in the JSON `commands` array, with environment variable names only. No secret values are present. Harness entry points are `tools/disposable-mysql/run.py` and `worker.php`.

## Migration rehearsal

Started from an empty disposable schema, applied **61 pre-integrity migrations**, inserted synthetic legacy data (3 assessment attempts, 3 VR sessions and 2 legacy duplicate step completions), then applied **3 PHVR-001 migrations + 2 PHVR-002 migrations**, for **66 total**. Every original legacy column/value was compared exactly and preserved; new snapshot/provenance columns remain NULL and no fake historical snapshots were created. Legacy canonical SHA-256: `e9fd96a4c8c4dfd220a4c7eb4c546315db8573146201d302b87b3c6a360dcdd1`.

Assessment migration down/up was tested **only while snapshot/provenance tables were empty**; VR down methods correctly refused destructive rollback with LogicException. Re-running all recorded migrations was a no-op. Real-data migration rollback remains prohibited without its reviewed retention runbook.

The rehearsal exposed MySQL error 1553: InnoDB had replaced its implicit `user_id` foreign-key index with the resumable composite index, making the old down method unable to drop it. The migration now restores a single-column index when missing before dropping the composite. Forward `up()` and all assessment/VR services remain unchanged. Final MySQL rehearsal proves the correction.

## Two-process concurrency

Each pair uses two independent PHP OS processes and distinct MySQL `CONNECTION_ID()` values. Both establish a connection and signal ready before the parent sends `GO` to both. A **test-only 350 ms pause after the first real FOR UPDATE acquisition** ensures actual lock contention; service locking is unmodified. Operation intervals overlap in every pair; lock timing is archived. There are 17 pairs / 34 worker executions, with per-pair PID uniqueness (OS may reuse PIDs across pairs).

| Case | PIDs | MySQL connections | Overlap | Actual outcome |
|---|---|---|---|---|
| assessment concurrent START | 14564 / 7984 | 15 / 16 | 0.442s | success, success |
| assessment identical concurrent SUBMIT zero score | 44568 / 50028 | 23 / 24 | 0.448s | success, success |
| assessment finalized retake START | 51580 / 45220 | 32 / 31 | 0.443s | success, success |
| assessment conflicting concurrent SUBMIT | 29560 / 53048 | 35 / 36 | 0.463s | success, expected rejection/injection (409) |
| assessment transaction rollback after progress write | 55068 / 54944 | 48 / 47 | 0.415s | expected rejection/injection (0), expected rejection/injection (0) |
| VR empty-session concurrent START | 5892 / 54984 | 55 / 56 | 0.431s | success, success |
| VR duplicate STEP conflicting telemetry | 46652 / 49712 | 59 / 60 | 0.410s | success, success |
| VR concurrent RESUME keeps accepted evidence | 53152 / 53848 | 65 / 66 | 0.413s | success, success |
| VR incomplete concurrent FINISH fails closed | 53336 / 46616 | 71 / 72 | 0.398s | expected rejection/injection (422), expected rejection/injection (422) |
| VR duplicate final STEP | 10152 / 43732 | 78 / 77 | 0.406s | success, success |
| VR transaction rollback after progress write | 13316 / 55024 | 83 / 84 | 0.408s | expected rejection/injection (0), expected rejection/injection (0) |
| VR concurrent FINISH conflicting telemetry | 24368 / 38296 | 89 / 90 | 0.427s | success, success |
| VR evidence after finalization rejected | 52344 / 49296 | 100 / 99 | 0.377s | expected rejection/injection (422), expected rejection/injection (422) |
| VR competing explicit REPLACEMENT | 51116 / 22584 | 108 / 107 | 0.442s | success, expected rejection/injection (409) |
| Quest-device concurrent START | 52992 / 36320 | 116 / 115 | 0.448s | success, success |
| Quest-device concurrent RESUME | 50596 / 17092 | 120 / 119 | 0.426s | success, success |
| VR last STEP versus FINISH | 54008 / 52920 | 125 / 126 | 0.388s | success, expected rejection/injection (422) |

Expected integrity errors and deliberately injected exceptions are successful negative tests, not failed acceptance cases. In conflicting assessment submit, exactly one payload wins, the other returns 409, persisted answers/score/fingerprint match the winner. Same-payload submit and start return identical full results. A failed pretest keeps score zero and unlocks VR readiness; official VR score remains NULL. Finish retries retain full official facts and the first winning telemetry.

## Fact, constraint and atomicity checks

- One active session per tested user path, one snapshot package on repeated start; started_at and question/option order stay unchanged; final assessment permits a new retake.
- No duplicate official answers, accepted steps/events or user/module progress. Legacy duplicates remain preserved and separate from fresh-session assertions.
- Snapshot unique and user/module progress unique indexes reject duplicate inserts with MySQL 1062; `index_inventory` records actual indexes. VR step rows and user answers rely on service serialization for tested deduplication; no nonexistent unique constraint is claimed.
- Both assessment and VR tests inject a failure **after progress write**, then compare all inspected facts/progress before and after: no partial commit. Successful retries work afterward.
- Missing evidence prevents finish; final-step/finish race either rejects early finish then succeeds on retry, or finalizes after the step. Finalized sessions reject new evidence, and repeated finish cannot mutate official facts.
- Rule snapshots survive MySQL JSON round trips and validation during start/resume/step/finish. No fabricated 0→100 score conversion.

## Trial history and scope limits

Earlier attempts are retained: run-01 failed before DB access because an internal Docker network did not publish a port; run-02/run-03 corrected synthetic fixture assumptions (enum value and non-column attempt_number); run-04 exposed the real rollback-index defect; run-05 corrected runner serialization expectations. Run-06 and subsequent final runs passed, with additional winner-payload assertions in the final verified run. None of the unsuccessful trials is reported as PASS.

This proves the listed schedules at the application-service/database boundary, not every possible transaction interleaving, HTTP transport concurrency, token-exchange atomicity, physical Quest operation or production readiness. HTTP ownership/device routes retain the targeted feature-test gate, and real device E2E remains OPEN. A modified authenticated client can still submit valid action slugs; see the threat model.
