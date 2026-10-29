# Route authorization inventory — 007F

289 route declarations retain method/URI/action/declared middleware. Only POST api/v1/auth/logout excludes EnsureActiveApiAccount; auth:sanctum remains.126 other Sanctum routes keep ACTIVE plus all prior roles/throttles.

Resolved current pipeline is recorded below. The baseline log captured declared middleware; resolved_without_exclusions is a current framework derivation, not a separately booted historical pipeline. Bound-model lookup remains before ACTIVE where framework priority applies.

| Method | URI | Excluded | Resolved middleware |
|---|---|---|---|
| GET,HEAD | `api/v1/media/{path}` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/register` |  | Illuminate\Routing\Middleware\ThrottleRequests:10,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/login` |  | Illuminate\Routing\Middleware\ThrottleRequests:10,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/google` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/webxr/exchange` |  | Illuminate\Routing\Middleware\ThrottleRequests:20,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/forgot-password` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/reset-password` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/app/settings` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/public/certificates/{certificateId}/verify` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/auth/me` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/auth/logout` | App\Http\Middleware\EnsureActiveApiAccount | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/auth/webxr/handoff` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:20,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/profile` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/profile` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| PUT | `api/v1/profile/password` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/home` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/modules/{moduleSlug}/readiness` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/edukasi` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/edukasi/{slug}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/education/modules` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/education/modules/{slug}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/sources` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/categories` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/{slug}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/assessments/{moduleSlug}/{type}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/assessments/{assessment}/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/modules/{module}/assessments/{type}/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/assessment-attempts/{attempt}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/assessment-attempts/{attempt}/submit` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:20,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/assessment-attempts/{attempt}/result` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/pairings/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/pairings/current` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/pairings/{pairing}/cancel` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/sessions/current` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/sessions/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/sessions/{session}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/reports/production-path` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/certificates/production-path/generate` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/certificates/production-path/download` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/webxr/sessions/current` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/webxr/sessions/{session}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/events` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:120,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/step-complete` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/mistakes` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/finish` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/interrupt` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/status` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/readiness` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/modules/{moduleSlug}/launch-readiness` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/readiness/{moduleId}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai/conversations` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai/conversations` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai/conversations/{conversation}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai/conversations/{conversation}/messages` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai/chat` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/overview` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/achievements` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/sessions/{analytics}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/leaderboard/global` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/leaderboard/modules/{module}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/user/progress` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/chat/start` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/chat/ask` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions/{session}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions/{session}/messages` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/avatar/profiles` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/avatar/guide` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/avatar/ask` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\ThrottleRequests:30,1, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/avatar/scenes/{sceneKey}/prompts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/admin/dashboard/summary` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/users` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/users/{user}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/users/{user}/role` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/cohorts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/cohorts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/cohorts/{cohort}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/cohorts/{cohort}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/cohorts/{cohort}/members` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/cohorts/{cohort}/members` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| DELETE | `api/v1/admin/cohorts/{cohort}/members/{user}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/modules` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/modules/{module}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/modules/{module}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/scenes` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/scenes/{scene}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/scenes/{scene}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/assessments` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/assessments/{assessment}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/assessments/{assessment}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/questions` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/questions` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/questions/{question}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/questions/{question}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/attempts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/attempts/{attempt}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/scores/summary` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/reports/learning-outcomes` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/reports/student-performance` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/reports/student-performance/export.csv` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/completions` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/completions/{user}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/certificates` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/certificates/eligibility` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/audit-logs` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/audit-logs/{auditLog}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/vr-scene-contents` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/vr-scene-contents` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/vr-scene-contents/{content}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PATCH | `api/v1/admin/vr-scene-contents/{content}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/vr-scene-layouts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/vr-scene-layouts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| PUT | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}/publish` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| POST | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}/archive` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserCanAccessAdminDashboard |
| GET,HEAD | `api/v1/admin/ai/knowledge-sources` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| POST | `api/v1/admin/ai/knowledge-sources` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| GET,HEAD | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| PUT,PATCH | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| DELETE | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| POST | `api/v1/admin/ai/knowledge-sources/{source}/reprocess` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| PATCH | `api/v1/admin/ai/knowledge-sources/{source}/toggle` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| GET,HEAD | `api/v1/admin/ai/avatars` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| POST | `api/v1/admin/ai/avatars` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| GET,HEAD | `api/v1/admin/ai/avatars/{avatar}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| PUT,PATCH | `api/v1/admin/ai/avatars/{avatar}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| DELETE | `api/v1/admin/ai/avatars/{avatar}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| PATCH | `api/v1/admin/ai/avatars/{profile}/toggle` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| GET,HEAD | `api/v1/admin/ai/scene-prompts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| POST | `api/v1/admin/ai/scene-prompts` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| GET,HEAD | `api/v1/admin/ai/scene-prompts/{scene_prompt}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| PUT,PATCH | `api/v1/admin/ai/scene-prompts/{scene_prompt}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| DELETE | `api/v1/admin/ai/scene-prompts/{scene_prompt}` |  | Illuminate\Auth\Middleware\Authenticate:sanctum, Illuminate\Routing\Middleware\SubstituteBindings, App\Http\Middleware\EnsureActiveApiAccount, App\Http\Middleware\EnsureUserIsAdmin |
| POST | `api/v1/vr/headset/pair` |  | Illuminate\Routing\Middleware\ThrottleRequests:5,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/heartbeat` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/unpair` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/start` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| PUT | `api/v1/vr/headset/sessions/{session}/progress` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/step-complete` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/complete` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/interrupt` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/events` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/quiz-events` |  | Illuminate\Routing\Middleware\ThrottleRequests:20,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/stage-results` |  | Illuminate\Routing\Middleware\ThrottleRequests:20,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/hint-logs` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/headset/sessions/{session}/unified-events` |  | Illuminate\Routing\Middleware\ThrottleRequests:60,1, Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/ai/hint` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/ai/reminder` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/ai/feedback` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/vr/scenes` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/vr/scenes/{slug}` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/vr/scenes/{slug}/steps` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/layout` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/content` |  | Illuminate\Routing\Middleware\SubstituteBindings |
| POST | `api/v1/vr/pairings/confirm` |  | Illuminate\Routing\Middleware\SubstituteBindings |
