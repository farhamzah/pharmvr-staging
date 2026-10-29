# Local sanitized candidate: secure provisioning

This independent source snapshot is a PHVR-ADMIN-004 review candidate, not an approved deployment. No remote is configured. Historical PHVR-001 documents describe the preserved original checkpoint; their excluded screenshot evidence remains there.

## Account initialization

After separate operational authorization, verify the intended environment and database before running any seed or provisioning command. This task has not provisioned any operational account.

1. Prepare the environment securely. Supply fresh application and service secrets outside Git. Templates deliberately contain no credential values.
2. Review the existing migrations through the normal release procedure. This candidate adds no migration.
3. Initialize role definitions using `php artisan db:seed --class=RbacSeeder` only against the authorized database. Role definitions and permission grants are preserved; this no longer promotes an arbitrary existing admin.
4. Run `php artisan studio:provision-admin` from a trusted local terminal without recording input. Confirm the new-super-admin operation and enter name/email. Enter an operator-selected unique password twice using the hidden prompts. Passwords require 16–72 characters with letters, numbers and symbols and at most 72 bytes. There is no password CLI option or environment-variable fallback. Hidden input failure aborts rather than echoing.
5. Existing accounts are rejected; use an independently authorized account-management/recovery flow for them. Successful creation assigns canonical and legacy super-admin roles without prerequisite bypass and writes sanitized audit events. Console access is privileged; restrict OS/database access and retain operator change records.

Legacy AdminUserSeeder, UserSeeder and VrSeeder always fail before writes. Default DatabaseSeeder no longer calls account/VR/AI demo seeders; it and ContentSeeder, AiSeeder and DummyCategorySeeder reject environments other than local/testing. Their local content operations may truncate data: never point a demo environment at operational data. Factories generate fresh random credentials; tests may override them explicitly inside guarded in-memory SQLite.

## Preservation and limitations

No existing account is rotated by this change. Original fixed credentials remain ACTIVE_UNKNOWN until Owner investigates usage and separately authorizes any needed revocation. Original public history is untouched. Deployment scripts are preserved for provenance and were not run; their origin/master assumptions are not suitable instructions for this independent repository.

Run tests with `php tools/phvr-test.php`. The existing guard refuses local environment files, configuration cache, or database settings other than the approved in-memory test setup. Dependency directories and build/cache outputs are local, ignored, and outside the committed snapshot.
