# Route authorization diff — PHVR-BE-IMP-006F

289 route records compared; 127 receive EnsureActiveApiAccount after auth:sanctum; 162 unchanged. Methods, URIs, controllers, existing role middleware and throttles are identical.

One protected v1 group contains auth/me, logout, handoff creation, profile, home/readiness, education/news, assessments, learner VR pairing/session/report/WebXR, AI, analytics, admin.dashboard subgroups and admin/ai with admin. API Admin now shares the ACTIVE outer guard; its existing role checks remain. Web Admin routes are unchanged.

Missing bearer is rejected by Sanctum (401) before the new guard. Persisted inactive/deleted account is rejected with the existing full 403 error envelope. Route binding can still return 404 for a missing bound model before controller entry; this patch does not standardize every error.

## Exact protected route inventory

| Method | URI | Final middleware |
|---|---|---|
| GET,HEAD | `api/v1/auth/me` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/auth/logout` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/auth/webxr/handoff` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:20,1 |
| GET,HEAD | `api/v1/profile` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/profile` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| PUT | `api/v1/profile/password` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/home` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/modules/{moduleSlug}/readiness` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/edukasi` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/edukasi/{slug}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/education/modules` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/education/modules/{slug}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/sources` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/categories` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/news/{slug}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/assessments/{moduleSlug}/{type}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/assessments/{assessment}/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/modules/{module}/assessments/{type}/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/assessment-attempts/{attempt}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/assessment-attempts/{attempt}/submit` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:20,1 |
| GET,HEAD | `api/v1/assessment-attempts/{attempt}/result` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/pairings/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/pairings/current` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/pairings/{pairing}/cancel` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/sessions/current` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/sessions/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/sessions/{session}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/reports/production-path` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/certificates/production-path/generate` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/certificates/production-path/download` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/webxr/sessions/current` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/webxr/sessions/{session}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/events` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:120,1 |
| POST | `api/v1/vr/webxr/sessions/{session}/step-complete` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| POST | `api/v1/vr/webxr/sessions/{session}/mistakes` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:60,1 |
| POST | `api/v1/vr/webxr/sessions/{session}/finish` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/vr/webxr/sessions/{session}/interrupt` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/status` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/readiness` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/modules/{moduleSlug}/launch-readiness` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/vr/readiness/{moduleId}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai/conversations` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai/conversations` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai/conversations/{conversation}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai/conversations/{conversation}/messages` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| POST | `api/v1/ai/chat` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| GET,HEAD | `api/v1/analytics/overview` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/achievements` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/sessions/{analytics}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/leaderboard/global` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/leaderboard/modules/{module}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/analytics/user/progress` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/chat/start` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| POST | `api/v1/ai-assistant/chat/ask` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions/{session}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/chat/sessions/{session}/messages` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/ai-assistant/avatar/profiles` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| POST | `api/v1/ai-assistant/avatar/guide` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| POST | `api/v1/ai-assistant/avatar/ask` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, throttle:30,1 |
| GET,HEAD | `api/v1/ai-assistant/avatar/scenes/{sceneKey}/prompts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount |
| GET,HEAD | `api/v1/admin/dashboard/summary` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/users` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/users/{user}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/users/{user}/role` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/cohorts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/cohorts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/cohorts/{cohort}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/cohorts/{cohort}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/cohorts/{cohort}/members` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/cohorts/{cohort}/members` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| DELETE | `api/v1/admin/cohorts/{cohort}/members/{user}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/modules` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/modules/{module}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/modules/{module}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/scenes` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/scenes/{scene}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/scenes/{scene}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/assessments` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/assessments/{assessment}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/assessments/{assessment}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/questions` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/questions` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/questions/{question}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/questions/{question}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/attempts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/attempts/{attempt}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/scores/summary` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/reports/learning-outcomes` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/reports/student-performance` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/reports/student-performance/export.csv` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/completions` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/completions/{user}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/certificates` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/certificates/eligibility` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/audit-logs` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/audit-logs/{auditLog}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/vr-scene-contents` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/vr-scene-contents` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/vr-scene-contents/{content}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PATCH | `api/v1/admin/vr-scene-contents/{content}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/vr-scene-layouts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/vr-scene-layouts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| PUT | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}/publish` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| POST | `api/v1/admin/vr-scene-layouts/{vrSceneLayout}/archive` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin.dashboard |
| GET,HEAD | `api/v1/admin/ai/knowledge-sources` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| POST | `api/v1/admin/ai/knowledge-sources` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| GET,HEAD | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| PUT,PATCH | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| DELETE | `api/v1/admin/ai/knowledge-sources/{knowledge_source}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| POST | `api/v1/admin/ai/knowledge-sources/{source}/reprocess` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| PATCH | `api/v1/admin/ai/knowledge-sources/{source}/toggle` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| GET,HEAD | `api/v1/admin/ai/avatars` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| POST | `api/v1/admin/ai/avatars` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| GET,HEAD | `api/v1/admin/ai/avatars/{avatar}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| PUT,PATCH | `api/v1/admin/ai/avatars/{avatar}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| DELETE | `api/v1/admin/ai/avatars/{avatar}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| PATCH | `api/v1/admin/ai/avatars/{profile}/toggle` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| GET,HEAD | `api/v1/admin/ai/scene-prompts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| POST | `api/v1/admin/ai/scene-prompts` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| GET,HEAD | `api/v1/admin/ai/scene-prompts/{scene_prompt}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| PUT,PATCH | `api/v1/admin/ai/scene-prompts/{scene_prompt}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |
| DELETE | `api/v1/admin/ai/scene-prompts/{scene_prompt}` | api, auth:sanctum, App\Http\Middleware\EnsureActiveApiAccount, admin |

## Explicit unchanged API exceptions

| Method | URI | Existing middleware |
|---|---|---|
| GET,HEAD | `api/v1/media/{path}` | api |
| POST | `api/v1/auth/register` | api, throttle:10,1 |
| POST | `api/v1/auth/login` | api, throttle:10,1 |
| POST | `api/v1/auth/google` | api |
| POST | `api/v1/auth/webxr/exchange` | api, throttle:20,1 |
| POST | `api/v1/auth/forgot-password` | api |
| POST | `api/v1/auth/reset-password` | api |
| GET,HEAD | `api/v1/app/settings` | api |
| GET,HEAD | `api/v1/public/certificates/{certificateId}/verify` | api, throttle:60,1 |
| POST | `api/v1/vr/headset/pair` | api, throttle:5,1 |
| POST | `api/v1/vr/headset/heartbeat` | api, throttle:60,1 |
| POST | `api/v1/vr/headset/unpair` | api |
| POST | `api/v1/vr/headset/sessions/start` | api |
| PUT | `api/v1/vr/headset/sessions/{session}/progress` | api |
| POST | `api/v1/vr/headset/sessions/{session}/step-complete` | api, throttle:60,1 |
| POST | `api/v1/vr/headset/sessions/{session}/complete` | api |
| POST | `api/v1/vr/headset/sessions/{session}/interrupt` | api |
| POST | `api/v1/vr/headset/sessions/{session}/events` | api, throttle:60,1 |
| POST | `api/v1/vr/headset/sessions/{session}/quiz-events` | api, throttle:20,1 |
| POST | `api/v1/vr/headset/sessions/{session}/stage-results` | api, throttle:20,1 |
| POST | `api/v1/vr/headset/sessions/{session}/hint-logs` | api, throttle:60,1 |
| POST | `api/v1/vr/headset/sessions/{session}/unified-events` | api, throttle:60,1 |
| POST | `api/v1/vr/ai/hint` | api |
| POST | `api/v1/vr/ai/reminder` | api |
| POST | `api/v1/vr/ai/feedback` | api |
| GET,HEAD | `api/v1/vr/scenes` | api |
| GET,HEAD | `api/v1/vr/scenes/{slug}` | api |
| GET,HEAD | `api/v1/vr/scenes/{slug}/steps` | api |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/layout` | api |
| GET,HEAD | `api/v1/vr/scenes/{sceneSlug}/content` | api |
| POST | `api/v1/vr/pairings/confirm` | api |

Headset/device-token actions, public handoff exchange, Google/register/reset, public scenes/AI routes are not certified by this guard. No claim that all API access is protected.
