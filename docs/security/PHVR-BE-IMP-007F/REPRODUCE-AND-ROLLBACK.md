# Reproduction and rollback — 007F

Local base006F checkpoint: `7ae0116934636f0c3d16df247d1fa531435c0841`, tree `d8a749f3a55a5b67bfec44ae3676a1dbe3af3178`, parentQ `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`. The checkpoint contains exactly four reviewed source/test files and seven task-owned docs. Four source/test byte hashes match PM and Agent A. Git normalized CRLF to LF in two documentation files only (ROUTE-AUTH-DIFF.md/TEST-RECEIPTS.json); original006F working docs were not edited. This local commit is recoverability evidence, not source-custody approval.

007F checkout `E:/Flutter/pharmvrpro/.worktrees/phvr-be-imp-007f-issuers`, branch `codex/phvr-be-imp-007f-issuers`. No remote configured/used. Existing Q checkout is unchanged. The vendor junction reads existing `E:/PharmVR-QA/PHVR-QA-BE-005/source/vendor`; no install, update or fetch. Test-only adapter rebinds App/Tests/Database class maps to007F and asserts project class origins, retaining original TestDatabaseGuard/TestCase/Http prevention. Original tests remain unchanged except the exact one-method amendment separately approved by PM in007F; config/migrations/006F ACTIVE middleware remain read-only.

External artifacts: `E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-007F/`. The runner uses PHP `-n`, explicit local extensions, PDO SQLite only, no inherited credentials, SQLite `:memory:`, array mail/cache/session, null logs and disabled URL/socket/mail/process transports. No .env/config-cache allowed. Only synthetic RefreshDatabase test migrations occur, never a persistent database or manual migration command. Initial Google transport failures are retained; correction exists solely in the new test-local fake with a throwing transport and stray-request denial.

Authorized local reproduction:

```powershell
python E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-007F/run_offline.py repeat-security --colors=never tests/Feature/Security
python E:/Flutter/pharmvrpro/.artifacts/PHVR-BE-IMP-007F/run_offline.py repeat-full --colors=never
```

The initial full run's five conflicting logout assertions remain in final-full.log/JSON/JUnit. PM then approved one historical method amendment. amended-security records49 tests775 assertions PASS; amended-full records437 tests4208 assertions PASS with44 inherited deprecations. No skip/filter removed tests. Each run records all six required hashes before/after (baseline records five before the new test exists); missing selected files fail closed. Wrapper exit includes source mismatch, not only PHP exit. Before/after hashes are not OS atomic locks. verify_amendment.py proves all bytes outside the method unchanged; initial verify_candidate.py/package_owner.py describe the pre-amendment PARTIAL state and are historical helpers, not current acceptance commands.

007F is retained uncommitted with exact source hashes, patch and independent review receipts. To abandon the candidate, leave this isolated worktree unused/unmerged and retain its evidence; no production rollback is needed. Do not reset/clean Q,006F, canonical or D; do not run migrate:rollback/down. Do not recursively delete through vendor junction. Any later deliberate worktree cleanup or code reversal requires review of the exact target and would restore the recorded alternate-issuer/logout defects. No remote source, private backup, service, learner data or VPS was changed.
