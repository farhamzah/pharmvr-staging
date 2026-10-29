# AUTH-CONTRACT v0.2 — disposable offline candidate

Observed 26 October 2026 Asia/Jakarta. Base Q `ff5435039665bbc5b3e5c768e0ea39ba962a2d2e`, tree `1d35701ed0382c2008f2351dab5e28a80e9e5dad`; exact patch/source hashes accompany this document. This is a client integration contract, not Flutter/WebXR E2E, a deployed API, or source acceptance.

## Student Web / Android integration table

All paths below are relative to an **unapproved future API origin**. No new hostname or localhost hosting default is prescribed. Clients send `Accept: application/json`, JSON body and bearer only where required. Test IDs below are methods in `tests/Feature/Security/PhvrBeImp006fSecureAuthTest.php` (prefix `test_`).

| Method / endpoint | Request | Observed outcome and client handling | Test ID |
|---|---|---|---|
| POST `/api/v1/auth/login` | `email: required email`, `password: required string`, `device_name: optional nullable string max255` | ACTIVE + correct credentials:200; retain `data.token`, parse `data.user`. Existing 10/min throttle remains. | `active_login_me_profile_logout_and_revoked_reuse` |
| POST `/api/v1/auth/login` | Same; pending/suspended/inactive/unknown status, wrong password or unknown email | Same422 message and `errors.email`; no new bearer. No account-status-specific public login message. Timing equivalence is not claimed. | `non_active_credentials_match_unknown_and_wrong_password_without_tokens` (5 datasets), `active_wrong_password_unknown_email_and_invalid_input_issue_no_tokens` |
| POST `/api/v1/auth/login` | Missing/invalid fields |422 validation envelope; first error can be shown by existing client. | `active_wrong_password_unknown_email_and_invalid_input_issue_no_tokens` |
| GET `/api/v1/auth/me` | `Authorization: Bearer <token>` |200 user directly in `data`, not `data.user`. No token rotation. | `active_login_me_profile_logout_and_revoked_reuse` |
| GET `/api/v1/profile` | Bearer |200 existing profile resource, unchanged. | `active_login_me_profile_logout_and_revoked_reuse` |
| POST `/api/v1/auth/logout` | Bearer; no required body |ACTIVE:200 full success envelope with null data; delete current bearer only. Another client token remains valid. | `two_clients_have_distinct_tokens_and_logout_revokes_only_current_token` |
| GET me / POST WebXR start | Absent, invalid, deleted, per-token expired or older-than-global-expiry bearer |401 existing unauthenticated envelope; client may expire its matching generation. | `absent_invalid_stale_and_expired_bearers_are_unauthorized` |
| Protected me/profile/logout/mobile current+start/WebXR current+start/handoff creation | Valid bearer, persisted account changed to non-ACTIVE |403 full standardized envelope. Before business action, no non-token DB state change. No automatic session grant, score, evidence or scene unlock. | `disabling_account_rejects_existing_bearer_before_protected_actions` (5 datasets,8 routes) |
| POST `/api/v1/vr/webxr/sessions/{session}/{events,step-complete,finish,interrupt}` | Valid suspended-account bearer, own/foreign inert existing session |403 before controller mutation; missing bound session ID returns404 instead. Binding can read DB before guard. No evidence/session/score change. | `disabled_bound_session_requests_never_mutate_but_missing_binding_remains_404` |
| GET `/api/v1/admin/dashboard/summary` | ACTIVE bearer role super_admin/admin/instructor/student |200 for existing allowed roles;403 student. Disabled roles403 before dashboard. Existing Admin policies remain. | `active_role_policies_remain_and_disabled_roles_are_denied` (4 datasets) |
| POST login,11th attempt in window | Same synthetic client |429 `success:false,message:"Too Many Attempts."`; baseline handler does **not** preserve Retry-After. No change made. | `login_throttle_still_allows_ten_attempts_then_rejects_eleventh` |

The route receipt proves127 existing Sanctum route records received the guard;31 API route records remain outside it. It is not a claim that every API or every possible business state was tested. Exact route inventory and exceptions: `ROUTE-AUTH-DIFF.md`.

## Exact envelopes and user schema

Observed200 login:

```json
{"success":true,"message":"Login successful","data":{"user":"<UserResource object>","token":"<redacted bearer>"},"meta":null,"errors":null}
```

`UserResource` fields unchanged: integer `id`, `name`, `email`, `role`, `can_bypass_prerequisites`, `profile`, `preferences` object or null when the relationship is absent, `created_at`, `updated_at`. Profile exposes existing nullable first_name,last_name,phone,phone_number,avatar_url,bio,university,institution,semester,nim,birth_date,gender. No password/token/hash inside user. Actual synthetic fixture files show concrete types/nulls; they do not contain real accounts.

Observed401:

```json
{"success":false,"message":"Unauthenticated."}
```

Observed inactive403 (reuses Admin's existing error text/envelope):

```json
{"success":false,"message":"Account is not active.","data":null,"meta":null,"errors":null}
```

Observed credential422:

```json
{"success":false,"message":"The provided credentials are incorrect.","errors":{"email":["The provided credentials are incorrect."]}}
```

Missing-field422 uses the same validation keys but field-specific messages. Do not assume401/422 contain `data/meta/errors` keys of the success/full403 envelope. Existing privileged role-denial bodies can differ; this patch does not normalize all API errors. A missing bound route model can still return404 before controller entry.

## Existing client compatibility evidence, not execution

Read pinned Flutter REL003B `eeae2f4ea53443877b3cdcbf274e23b9e46ae866`: `lib/features/auth/data/data_sources/auth_data_source.dart`, `lib/core/network/dio_provider.dart`, `lib/features/auth/presentation/providers/auth_provider.dart` and repository implementation. Login posts email/password, repository consumes data.user/data.token, me consumes data. Dio handles422 via errors/message; generic403 becomes ApiException(message,statusCode), **not automatic expireSession**. AuthNotifier's logout closes the local generation first and reports unconfirmed server sign-out if remote logout fails. Stale responses are cancelled by generation. No Flutter source changed or app run.

Consequence:403 after suspension is server denial, but a client may retain its local signed-in UI/token until explicit logout or later handling. B/C need a separately approved UX decision; no fallback grant or API401 conversion was introduced. Login200, existing422 and current-token logout remain compatible at schema level. No assertion of complete integration acceptance.

## Token, status and authority boundaries

- Login checks password before `User::isActive()` for an existing user, then creates the existing Sanctum token. Unknown email still short-circuits; this does not prove timing side-channel resistance.
- ACTIVE is exact `User::STATUS_ACTIVE` (`active`). Existing statuses pending/suspended/inactive are denied. Missing/unknown/case-mismatched persisted status fails closed. DB migration default is active; this patch does not invent an approval policy or change registration defaults.
- Middleware reads the persisted account through `fresh()->isActive()`; a stale/session principal cannot assert old ACTIVE state. Missing principal throws the existing AuthenticationException; missing persisted row is denied403. The original principal's current bearer stays attached for logout.
- Existing token abilities are `['*']`, not newly restricted capabilities. Authority comes from existing routes/role checks plus ACTIVE guard. Global Sanctum expiration43200 minutes (30 days), with earlier per-token expires_at honored; login's per-token expires_at remains null. No refresh/family mechanism added.
- Denial does not delete bearer rows. Sanctum can update last_used_at before the new guard; no claim of zero token metadata writes. Disabled logout is403, so server revocation is unconfirmed; reactivation can make a still-unexpired old token usable. This ticket gates access, not family revocation or concurrent lifecycle atomicity.
- A status change after a request's check is not transactionally serialized with every protected action. MySQL concurrency and atomic handoff/revocation remain separate gates.
- Public Google login and handoff exchange can still issue a token for a non-ACTIVE existing account; protected routes reject its use. Registration currently uses DB defaultACTIVE and issues a token; future non-ACTIVE default/policy would make it unusable in the guarded group. These issuers and default approval policy are out of scope.
- Device/headset routes, public VR AI/scenes, exchange, register/Google/reset/public endpoints and web Admin session behavior are outside this guard. Existing web Admin role/status checks are untouched. No active session, scene readiness or prerequisite is granted by this patch.

## OPEN contracts and next dependencies

R03 explicit denial versus active Resume remains UNKNOWN/CONFLICT; no Start/Resume business rule changed. All13 canonical production scenes/67 step definitions and assessment/OBE source are unchanged. Step fixture counts and software results are not official learner evidence or CPL attainment. Academic versioning of CPL→CPMK→Sub-CPMK/rubric/evidence remains unapproved.

Reset remains unchanged: broker-dependent status/error handling, route wiring, response uniformity, rate limiting, delivery/timeout/log-token safeguards and family revocation need a separate ticket. Flutter resetPassword catches errors into state while returning Future<void>; the screen can still infer success. Proposed **unimplemented** client outcomes: neutral accepted acknowledgment (“Jika akun memenuhi syarat, instruksi akan dikirim”), transport retry, stale/cancelled ignored. Neutral UX must not claim current backend uniformity or delivery.

Owner/ops must approve HTTPS Student Web, API and WebXR origins, redirects/callback allowlist, CORS/CSRF/cookies, CSP/service-worker cache exclusions, expiry/revocation and credential custody. No historical domain is promoted automatically. Next API ticket after independent review: atomic one-time handoff/parent binding, denial precedence and family revocation/idempotency with isolated MySQL concurrency. Reset follow-up and academic OBE mapping remain separate. No staging/live requests, B/C/E edits, Play/device work or credentials authorized here.
