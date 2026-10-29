# Local reproduction and rollback

Exact candidate: E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-008f-atomic-handoff on codex/phvr-be-imp-008f-atomic-handoff. HEAD982ea002aef6983e8232caf79c370bc09f48616d contains approved007F, not the uncommitted008F patch. Q and006F are not reset or repurposed.

Use only the existing PHP8.2.12 and already installed pinned Q vendor with the008F docs autoload adapter. The adapter verifies class origins and retains the original TestDatabaseGuard and Http::preventStrayRequests. phpunit.xml, guard and all historical tests remain unchanged. A vendor junction references E:/PharmVR-QA/PHVR-QA-BE-005/source/vendor read-only. No dependency installation or update is needed/authorized.

The external script E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/run_offline.py launches php -n with only mbstring/openssl/pdo_sqlite/sqlite3/fileinfo, disables URL wrappers and socket/process/mail entrypoints, uses a clean allowlisted environment with synthetic values, SQLite :memory:, array mail/cache/session, synchronous queue, and null logs. mysqlnd appears as a built-in extension but there is no pdo_mysql/mysqli driver; PDO driver inventory is sqlite only. Never replace this with an unconstrained artisan call against inherited environment/config.

Commands actually executed (prefix python E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/):

```
run_offline.py baseline-full --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/baseline-full-junit.xml
run_offline.py red --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/red-junit.xml tests/Feature/Security/PhvrBeImp008fAtomicHandoffTest.php
run_offline.py green-focused --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/green-focused-junit.xml tests/Feature/Security/PhvrBeImp008fAtomicHandoffTest.php
run_offline.py green-full --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/green-full-junit.xml
run_offline.py final-full --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/final-full-junit.xml
run_offline.py privacy-red --colors=never --filter test_database_exception_reaches_pipeline --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/privacy-red-junit.xml tests/Feature/Security/PhvrBeImp008fAtomicHandoffTest.php
run_offline.py reviewed-focused --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/reviewed-focused-junit.xml tests/Feature/Security/PhvrBeImp008fAtomicHandoffTest.php
run_offline.py reviewed-full --colors=never --log-junit E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-008F/reviewed-full-junit.xml
run_offline.py current-routes routes
run_offline.py current-runtime runtime
audit_scope.py
```

Baseline and RED were executed before product edits. Do not overwrite those receipts when reproducing; choose fresh labels and JUnit paths. Each launcher receipt records full PHP command, UTC time, exit code, before/after source SHA256 and stability. audit_scope.py verifies read-only Git metadata, all385 manifest paths, source lease,289 route equality and php -n -l on controller/new test/two docs adapters. It writes only task artifacts. Source hashes/patch are attached separately; ZIP is a bounded patch/evidence bundle, not a complete repo or custody backup.

No008F local commit, remote push, merge, backup, release or deployment is performed. Safe rollback is to stop using this disposable worktree and preserve its receipts; the verified007F checkpoint and originalQ/006F checkouts remain. If later authorized to revert code in this worktree, first verify reviewed working hashes and preserve the patch, then restore only the approved controller from982ea002aef6983e8232caf79c370bc09f48616d. Do not reset/clean other worktrees, remove user files, apply a generic migrate:rollback/down, or touch any database. New test/docs can remain as evidence without running the candidate.

Next required permission is a separately scoped disposable MySQL two-physical-connection acceptance harness with verified transactional schema, synthetic accounts, restricted network, failure/restore criteria and Owner custody approval. No such setup or credential access is initiated here. API/Flutter/WebXR/OBE/product follow-ups remain separately leased.
