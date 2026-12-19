# Beehive User Management

Install `vnrlabs/user-management` in a Laravel 13 host on PHP 8.5. Laravel discovers the provider, which loads configuration and translations. The host owns its auth configuration and may set `user-management.model` to a compatible Eloquent authenticatable model. Configure the Laravel provider separately when using that model for authentication.

The runtime includes the Laravel audit helper and shared contracts. Installation requires no concrete recorder. The host chooses its recorder for administrative operations.

Run `composer validate --strict --no-check-lock` and `composer --working-dir=tests/ci test` from this directory. The tests install a clean Laravel fixture host.

For a fresh database without a `users` table, publish with `php artisan vendor:publish --tag=user-management-migrations` and run `php artisan migrate`. The migration creates the default schema and rejects an existing table. To adopt existing accounts, set `user-management.schema.managed_by` to `host`, keep the host table and migrate it explicitly to the required account columns, nullable unique identifiers, and soft-delete state. Select a compatible model with `user-management.model`. It must be an Eloquent authenticatable model with SoftDeletes. Extend `LocalUser` to reuse casts and hidden fields. Alternate key types use a host-owned compatible schema. Package migration and rollback are no-ops in host mode. Run `php artisan user-management:schema:validate` after configuring the selected model and applying its migrations, before enabling protected services. Resolve the reported mismatches in host migrations and re-run validation.

Operation permissions are contributed through `beehive.permissions`. Native Gate resource abilities are `manageLocalAccount`, `createLocalAccount`, `listLocalAccounts`, and `changeOwnLocalPassword`. Define matching methods in the host model policy to narrow those decisions. Bind a custom `UserQueryScope` to apply tenant or account predicates before lookups, counts and pagination. Configure both the scope and the policy when restricting account visibility.

The built-in password policy requires at least 15 characters. Bind a subclass of `PasswordPolicy` to supply stricter native Laravel password rules, including optional compromised-password checks. Hashing remains host-configured. Temporary generation uses `temporary_password.generated_length` and fails visibly if the generated value cannot satisfy the policy.

Use `AccountFacts::fromAccount($account)` with a current account model resolved through trusted host access. It reports activation, deletion, verification, mandatory password change, and temporary expiry. Expiry is true at the deadline and afterwards. These facts carry no credential or access decision.

`UserService::list()` takes `UserFilters` and returns a native length-aware paginator of safe account data. Search matches name and the three identifiers. Filters support exact ID, partial name, exact or partial identifiers, activation, both verification flags, and inclusive UTC creation bounds. Sort by ID, name, identifiers, or creation time, with ID as the tie-breaker. Both `list()` and `get()` exclude soft-deleted accounts unless explicitly requested. Scope applies before totals and lookup.

Administrative writes require a compatible recorder on the caller's transaction connection for atomic rollback. After the outermost commit, the package attempts the native lifecycle event first and the optional after hook second. Each failure is reported with safe attribution even if another notification fails. A successful return means the account and audit writes committed. Notification delivery is in-process and has no durable retry guarantee.

`PasswordService::setTemporaryPassword()` takes an optional supplied password and an optional mandatory-change override. A generated password is available once through `takeGeneratedPassword()` after the outermost commit. For initial temporary provisioning, compose passwordless creation and temporary assignment in a compatible transaction. Each operation requires its own permission and records its own audit entry. The caller handles delivery.

`PasswordService::resetPassword($id, $password)` requires the administrative reset permission and target policy. `changePassword($currentPassword, $newPassword)` uses only the authenticated local account, requires its separate operation grant and correct current password, and clears temporary credential state on success. Account access, sessions, and tokens remain governed by the composed host.

## Host integration and verification

- Configure a matching Laravel auth provider and the intended guard. A host model may extend `LocalUser` to add its own role or token traits. User Management neither installs those packages nor manages their grants or credentials.
- Use the [approved permission list] to grant operations explicitly. Use the model policy and `UserQueryScope` together for tenant isolation.
- Use `UserService` for create, partial update, list/get, activate/deactivate, delete/restore, and email/mobile verification. Profile updates clear a verification timestamp when its normalized identifier changes. Soft-delete reserves identifiers and preserves credentials. Restore leaves the account inactive.
- Bind a compatible `AuditRecorder` for mutations. The package attributes entries to `vnrlabs/user-management`. A host may bind a trusted per-operation `AuditContext` for actor/effective actor, request, correlation, operation and tenant attribution. Hooks receive safe masked field changes and lifecycle events carry the account ID, operation ID, action and safe facts. Use host listeners for notifications and session or token consequences.
- Read `AccountFacts` from a freshly resolved trusted model to supply current facts to the host's chosen restriction evaluator. Temporary deadlines are stored and interpreted in UTC. Authentication, restriction decisions, HTTP rendering and public recovery workflows belong to the composed host or separately reviewed packages.

The [standalone install test](tests/InstallationTest.php) checks the dependency boundary. The [creation](tests/UserCreationTest.php), [scope](tests/UserReadTest.php), [journal](tests/UserJournalTest.php), and [temporary credential](tests/TemporaryPasswordTest.php) tests cover protected calls, safe payloads, transaction rollback and notification order using a neutral recorder and native Laravel.

## Standalone CI

Run `composer --working-dir=tests/ci test` with PHP 8.5, Git and Composer. The test fixture fetches the pinned standalone dependencies into a temporary directory. Development aliases exist only in the clean consumer fixture. See [migration provenance](MIGRATION_PROVENANCE.md) for the original source revision.
