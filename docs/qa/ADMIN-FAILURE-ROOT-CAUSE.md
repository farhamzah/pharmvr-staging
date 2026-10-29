# PHVR-W0-001 — five Web Admin failure root causes

Base checkpoint: `af893ffacf0322482d229f2a02683c635f588d29`. An unmodified checkout reproduces **22 Admin tests, 5 failures**. Patched full suite includes all five original tests unchanged. See review evidence `admin-baseline-confirmed.log/xml` and `laravel-full.log/xml`.

## Production defect

`bootstrap/app.php` registered a catch-all `Throwable` renderer that immediately returned `errors.500` for every `admin/*` request when `app.debug=false`. Laravel executes these rendering callbacks before its normal authentication/validation exception response handling (`vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php::render()`). Thus valid validation rejections and an unauthenticated request were incorrectly rendered as HTTP 500. Debugging had been disabled in the safe test environment, making the production defect visible.

| Existing failure | Intended response | Root cause / preservation |
|---|---|---|
| `VrSceneContentWebAdminTest::test_web_admin_rejects_invalid_json_payload` | Redirect to edit with `items_json` validation error | JSON validator correctly throws `ValidationException`; catch-all hid it. Validator unchanged. |
| `VrSceneLayoutWebAdminTest::test_web_admin_rejects_invalid_json_payload` | Redirect with `layout_json` error | Same renderer defect; JSON parsing unchanged. |
| `VrSceneLayoutWebAdminTest::test_web_admin_rejects_duplicate_component_ids` | Redirect with duplicate component ID error | `VrSceneLayoutValidator` correctly rejects duplicate; detection unchanged. |
| `VrSceneLayoutWebAdminTest::test_web_admin_rejects_unknown_component_type` | Redirect with component type error | Component allow-list remains unchanged. |
| `VrSceneLayoutWebAdminTest::test_unauthenticated_users_cannot_access_admin_ui` | Redirect to `/admin/login` | `AuthenticationException` was intercepted as 500; auth middleware unchanged. |

## Minimal repair and security regression tests

Remove the unconditional Admin catch-all. HTML requests fall through to Laravel's normal exception handling. Unexpected errors still use the existing `errors.500` view with `app.debug=false`; JSON/API rendering retains its existing sanitized envelope. No controller, validator, authorization rule, credential or route changed.

New `AdminExceptionRenderingTest` checks guest HTML redirect and JSON 401, student denial (existing HTML redirect to `/` with error, JSON 403), JSON validation 422, HTTP 403/404/419/429 status preservation, and sanitized unexpected HTML 500. It intentionally uses the existing student-denial contract rather than changing production authorization behavior. Original five tests were not loosened or rewritten.

The first local baseline trial overlapped a source edit and is not used as baseline evidence; `admin-baseline-confirmed` was rerun on the immutable approved checkpoint and reproduces all five failures. An early new test expected HTML student denial to be 403; source review showed `EnsureUserIsAdmin` intentionally redirects HTML and returns JSON 403, so the new test was corrected to the existing explicit contract. These test-development observations are not application regressions.

## Separate MySQL finding

Disposable MySQL rehearsal found that InnoDB can replace the implicit `user_id` foreign-key index with `assessment_attempts_resumable_lookup_index`. The legacy-transition migration's old `down()` then failed with error 1553 when dropping that index. The repair restores a single-column supporting index only when missing on MySQL, then removes the migration's index/columns. `up()` and all application integrity services remain unchanged. Down/up was exercised only before any synthetic snapshot/provenance data existed; this does not authorize rollback of real historical facts.

Rollback of the Admin code change can be performed through a separate reviewed source change restoring the prior handler, but that reintroduces these defects. Do not roll back the database or reset a working tree as a shortcut. The W0 migration edit only improves future explicit rollback; no schema migration was executed outside disposable testing.
