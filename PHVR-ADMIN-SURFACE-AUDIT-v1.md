# PHVR-ADMIN-001 · Admin surface audit

Audit date: 2026-10-09 (Asia/Jakarta). Agent: AGENT-D / ADMIN-STUDIO. Read-only inspection of the Flutter and Laravel checkouts, with implementation confined to the new Laravel task worktree.

| Surface | Repository / route | Capability | State |
| --- | --- | --- | --- |
| Laravel Blade | Canonical Laravel, `/admin/*`, `routes/web.php` | Session login; users, education, documents, assessments, VR scene content/layouts, sessions, progress, reports, AI, settings. Direct Eloquent data. | Active canonical admin in workspace map and Flutter README. |
| Next.js API client | Flutter repository `admin/src/app/admin/*` | API-backed dashboard, users, cohorts, modules, scenes, questions, assessments, attempts, completions, certificates, reports, audit log and scene content. `admin/src/lib/api.ts` calls `/api/v1/admin/*`. | Implemented but marked dormant by current Flutter README; outside Agent D write ownership. |
| Next.js early demo pages | Flutter `admin/src/app/(admin)/*` route group | Separate root/users/analytics/logs pages; root demo shows fixed patient/session KPIs. | Experimental duplicate within the Next app; unsuitable as source of learner metrics. |

## Connectivity, auth and route evidence

- Blade: `routes/web.php` has `/admin/login`, CSRF protected POST, logout, and `auth`, `admin`, throttle middleware; sensitive groups use permission gates. Database models and controllers supply the page data. No separate API hop is required.
- Next: `admin/src/lib/api.ts` defaults to localhost `/api/v1` or `NEXT_PUBLIC_API_BASE_URL`, attaches a bearer token from localStorage, and clears it on 401. `routes/api.php` exposes Sanctum protected admin endpoints. This is code connectivity, not a live integration verification in this audit.
- The old Flutter `docs/admin/PHARMVR_ADMIN_TECH_DECISION.md` recommends Next, but the current README explicitly says it is dormant. A stack switch needs PM ownership allocation; no third admin is proposed.

## Parity and gaps

Blade has operational content, documents, settings, VR session detail and AI controls that Next's `/admin` route set does not fully mirror. Next has cohorts, attempts, completions and certificates through admin APIs that Blade does not offer as equivalent management screens. Neither surface has approved editable OBE or a runtime-backed 13-scene learning journey authoring workflow. Existing Blade report and user-detail pages contained fixed or misleading claims; this task removes fixed claims from dashboard, student detail and AI analytics, and disables placeholder report exports. Remaining report pages need individual data-contract review before owner acceptance.

## Dirty-state protection

Canonical Laravel `E:/Flutter/pharmvrpro/backend`: `main` at `2cd468f33f79155383d697596f534724d500d7f8`, with unrelated modified and untracked admin/API/news/AI/schema files. Flutter main is also dirty. Neither was edited or reset. This task worktree was created clean from accepted `b9c228303c717b3ffc1a208abd8f42b0334a8356` on `codex/phvr-admin-001-studio`.

**Recommendation:** Continue PharmVR Studio on the existing Laravel Blade admin for this ownership scope. Preserve Next as a dormant, API-connected candidate. Decide migration only after PM review of route parity, auth storage, permissions, and a bounded Flutter owner allocation.
