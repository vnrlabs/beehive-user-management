<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\CreateUserData;
use VnrLabs\Beehive\UserManagement\IdentifierConflict;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserPolicy;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class UserDeletionTest extends UserHostTestCase
{
    public function test_deleted_accounts_keep_reserved_identifiers_and_restore_inactive(): void
    {
        $this->inHost(function (Application $app): void {
            UserMutationFixture::actor($app, UserPermissions::USER_CREATE, UserPermissions::USER_DELETE, UserPermissions::USER_RESTORE);
            $recorder = UserMutationFixture::recorder($app);
            $service = $app->make(UserService::class);
            foreach ([true, false] as $active) {
                $email = ($active ? 'active' : 'inactive').'@example.test';
                $model = new LocalUser;
                $model->forceFill(['name' => 'Member', 'email' => $email, 'is_active' => $active, 'password' => 'fixture-hash'])->saveOrFail();
                self::assertNotNull($service->delete($model->id)->deletedAt);
                self::assertNull(LocalUser::find($model->id));
                self::assertSame('fixture-hash', LocalUser::onlyTrashed()->findOrFail($model->id)->password);
                try {
                    $service->create(new CreateUserData('Duplicate', email: $email));
                    self::fail('Deleted identifiers must stay reserved.');
                } catch (IdentifierConflict) {
                    self::assertSame($email, LocalUser::onlyTrashed()->findOrFail($model->id)->email);
                }

                $restored = $service->restore($model->id);
                self::assertFalse($restored->active);
                self::assertNull($restored->deletedAt);
                self::assertSame($email, $restored->email);
            }
            self::assertSame(['user.deleted', 'user.restored', 'user.deleted', 'user.restored'], array_column($recorder->entries(), 'action'));
            self::assertStringNotContainsString('@example.test', json_encode($recorder->entries(), JSON_THROW_ON_ERROR));
            self::assertFalse(method_exists($service, 'forceDelete'));
            $app->make(Gate::class)->define(UserPolicy::ACCOUNT, static fn () => false);
            $this->expectException(AuthorizationException::class);
            try {
                $service->delete($model->id);
            } finally {
                self::assertNotNull(LocalUser::find($model->id));
                self::assertCount(4, $recorder->entries());
            }
        });
    }
}
