<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformContracts\PermissionCatalog;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UserAccess;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserPolicy;
use VnrLabs\Beehive\UserManagement\UserQueryScope;

require_once __DIR__.'/UserHostTestCase.php';

final class UserAuthorizationTest extends UserHostTestCase
{
    public function test_manifest_permissions_and_scope_are_independent_of_resource_policy(): void
    {
        $this->inHost(function (Application $app): void {
            $catalogue = new PermissionCatalog(static fn () => $app->tagged('beehive.permissions'));
            $definitions = $catalogue->discover();
            self::assertCount(13, $definitions);
            self::assertTrue($definitions[UserPermissions::AUDIT_READ]->isAuditRead);
            foreach ($definitions as $definition) {
                self::assertSame('vnrlabs/user-management', $definition->packageName);
                self::assertNotSame($definition->translationKey, __($definition->translationKey));
            }
            $actor = new LocalUser;
            $actor->forceFill(['name' => 'Operator'])->saveOrFail();
            $other = new LocalUser;
            $other->forceFill(['name' => 'Hidden'])->saveOrFail();
            $app['auth']->guard()->setUser($actor);
            $gate = $app->make(Gate::class);
            $access = $app->make(UserAccess::class);
            try {
                $access->listing();
                self::fail('Expected the operation grant to be required.');
            } catch (AuthorizationException) {
                self::assertTrue($gate->allows(UserPolicy::LIST, LocalUser::class));
            }
            $gate->define(UserPermissions::USER_READ, static fn (LocalUser $actor): bool => true);
            $gate->define(UserPolicy::ACCOUNT, static fn (LocalUser $actor, LocalUser $target): bool => false);
            try {
                $access->target($access->query(UserPermissions::USER_READ), $actor->id);
                self::fail('Expected the independent resource policy to deny.');
            } catch (AuthorizationException) {
                self::assertFalse($gate->allows(UserPermissions::PASSWORD_CHANGE));
            }
            self::assertTrue($gate->allows(UserPolicy::OWN_PASSWORD, $actor));
            self::assertFalse($gate->allows(UserPolicy::OWN_PASSWORD, $other));
            $app->instance(UserQueryScope::class, new class extends UserQueryScope
            {
                public function apply(Builder $query, Authenticatable $actor, string $operation): Builder
                {
                    return $query->whereKey($actor->getAuthIdentifier());
                }
            });
            $access = $app->make(UserAccess::class);
            self::assertSame(1, $access->listing()->paginate(10)->total());
            $this->expectException(ModelNotFoundException::class);
            $access->target($access->query(UserPermissions::USER_READ), $other->id);
        });
    }
}
