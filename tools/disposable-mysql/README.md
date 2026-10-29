# Disposable MySQL acceptance runner

Requirements: Docker Linux engine, official MySQL image pinned in `run.py`, Python 3, PHP 8.2+ with `pdo_mysql`, existing locked Composer vendor dependencies, and permission to create/remove a fresh disposable Docker container/network. The runner has **no existing host/database/credential option**. It never uses application `.env`; it refuses `.env`, `.env.testing`, cached config and inherited DB overrides in its PHP worker.

From this Laravel worktree:

```powershell
python tools/disposable-mysql/run.py --evidence ../phvr-w0-001-review/evidence/mysql-final --php C:/xampp/php/php.exe
```

Use a **new evidence directory per run**. The image is pinned by digest to the official `mysql:8.4` image retrieved for this task; Docker must be able to pull it if it is not already present. No dependency update occurs.

The launcher generates random credentials only in memory, creates a labelled container with `/var/lib/mysql` on tmpfs, a dedicated bridge network with inter-container communication disabled and a random port bound only to `127.0.0.1`. It verifies labels, mount/network membership and binding before any database connection. The restricted test account can access only its new testing schema. PHP checks server hostname/version/schema and an empty database before creating a run marker; later operations must match that marker and server UUID. Application service providers boot only after those checks.

The runner applies the pre-PHVR schema, inserts synthetic legacy records, applies integrity migrations and compares every original column/value. It exercises assessment migration down/up only before snapshots/provenance exist; VR down must explicitly refuse destructive loss. Re-running recorded migrations must do nothing.

Concurrency uses **two independent PHP processes and PDO/MySQL connection IDs**. Each reports readiness before the parent releases a stdin `GO` barrier. A test-only query listener pauses 350 ms after the first real `FOR UPDATE` acquisition, making the other process contend for the production service's lock. Evidence includes PID, connection ID, operation start/end, first lock acquisition/query time and overlap. This is service-level database acceptance, not real HTTP/device E2E. It does not change production locking code or claim arbitrary schedules are exhaustively verified.

Evidence includes redacted Docker command arguments, server identity/version, synthetic results and assertions. Passwords are passed by environment name to Docker and stdin to PHP, not printed or written to reports. `finally` validates the exact generated label/run ID before removing only that container and its ephemeral storage, then removes its network. If cleanup fails, record the generated IDs and remediate only those resources; never use broad prune/remove commands.

SQLite `tools/phvr-test.php` and `TestDatabaseGuard` remain unchanged and continue to reject MySQL. This runner is a separate, deliberately provisioned acceptance path.
