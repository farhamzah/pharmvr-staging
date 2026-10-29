# Reproduce and preserve the candidate

This is a local disposable experiment, not permission to import Q, use a remote, deploy, or provision a database. Expected worktree: `E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-006f-auth`; branch `codex/phvr-be-imp-006f-auth`; base Q `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`. Existing Q checkout is unchanged.

## Offline runner

Existing dependency directory `E:/PharmVR-QA/PHVR-QA-BE-005/source/vendor` is reused through a junction in the new worktree. No install/update/download or vendor edits. Composer's generated project map points to original Q; `offline-bootstrap.php` rebinds project classmap/PSR4 in memory and checks AuthService, User and Tests/TestCase resolve inside this experiment. Framework/dependency code remains read-only. The adapter does not replace tests or bypass TestDatabaseGuard/Http::preventStrayRequests.

`run_offline.py` in the external evidence folder starts PHP8.2.12 with `-n`, explicit local extensions and a fresh environment containing only OS/temp paths and synthetic test settings. SQLite is the only PDO driver loaded. pdo_mysql/mysqli, cURL and sockets extensions are not loaded; URL fopen, socket-client/mail/process-launch functions are disabled. Laravel HTTP stray requests remain prohibited by original TestCase. No `.env`, `.env.testing` or cached config is permitted. Mail/cache/session use array, queue sync, logs null. Test migrations run only inside disposable `:memory:`; no persistent DB or manual artisan migration is used.

Run the same authorized profile, from any directory:

```powershell
python E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-006F/run_offline.py repeat-focused --colors=never tests/Feature/Security/PhvrBeImp006fSecureAuthTest.php
python E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-006F/run_offline.py repeat-full --colors=never
```

Only rerun when authorized and needed. Windows sandbox initially made PHP is_readable false for readable files; the successful executions used the approved local execution escalation, with the same offline restrictions. Do not disable the guards or copy credentials to resolve environment failures. If the existing runtime/dependencies cannot be verified, stop NOT TESTED instead of installing or fetching.

Initial bootstrap mapping failure and sandbox readability failure occurred before test execution; their exit receipts remain in the evidence folder. The first full patched run exposed stale in-memory default-status fixtures. The middleware was fixed to consult persisted account status; old tests were not altered. All failed runs remain visible, separately from the final result.

## Rollback / disposal

No production rollback is needed: no remote, original checkout, source baseline, persistent schema or deployment was changed. Preserve the patch/receipts until PM decides. Do not run reset/clean on Q, canonical or D; do not run migrate:rollback/down. To abandon this experiment, leave its isolated branch/worktree unmerged and unused. Removal of the isolated worktree/junction and branch, if desired, is a separately deliberate local cleanup; a recursive operation must never follow the vendor junction into Q. No automatic removal is performed by this ticket.

If later approved code is applied elsewhere, rollback must be a reviewed reverse of the exact SOURCE.patch on that separate candidate, followed by relevant tests; it would deliberately restore the pre-patch inactive-account vulnerability and is not a safe production remedy. The Owner ZIP includes only the four scoped source/test files, task docs and sanitized receipts, no full repo/vendor/env/Git history/database.
