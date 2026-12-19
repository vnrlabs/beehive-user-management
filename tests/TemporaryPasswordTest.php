<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use VnrLabs\Beehive\UserManagement\CreateUserData;
use VnrLabs\Beehive\UserManagement\Events\UserCreated;
use VnrLabs\Beehive\UserManagement\Events\UserTemporaryPasswordAssigned;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\PasswordService;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class TemporaryPasswordTest extends UserHostTestCase
{
    public function test_temporary_credentials_and_compound_provisioning_follow_outer_transaction(): void
    {
        $this->inHost(function (Application $app): void {
            UserMutationFixture::actor($app, UserPermissions::USER_CREATE, UserPermissions::PASSWORD_SET_TEMPORARY);
            $recorder = UserMutationFixture::recorder($app);
            $registry = $app->make(UserService::class);
            $passwords = $app->make(PasswordService::class);
            $db = $app['db']->connection();
            $events = [];
            $app['events']->listen([UserCreated::class, UserTemporaryPasswordAssigned::class], static function ($event) use (&$events): void {
                $events[] = $event;
            });
            try {
                Carbon::setTestNow('2026-12-12 12:00:00 UTC');
                $db->beginTransaction();
                $account = $registry->create(new CreateUserData('Provisioned'));
                $app['config']->set('user-management.temporary_password.expires_after_minutes', 30);
                $result = $passwords->setTemporaryPassword($account->id);
                self::assertNull($result->takeGeneratedPassword());
                self::assertSame([], $events);
                $db->commit();

                $generated = $result->takeGeneratedPassword();
                self::assertSame(20, strlen($generated));
                self::assertNull($result->takeGeneratedPassword());
                self::assertTrue($result->account->mustChangePassword);
                self::assertSame('2026-12-12T12:30:00+00:00', $result->account->temporaryPasswordExpiresAt);
                self::assertTrue($app['hash']->check($generated, LocalUser::findOrFail($account->id)->password));
                self::assertSame(['user.created', 'password.temporary-assigned'], array_column($recorder->entries(), 'action'));
                self::assertSame([UserCreated::class, UserTemporaryPasswordAssigned::class], array_map(static fn ($event) => $event::class, $events));
                self::assertStringNotContainsString($generated, json_encode([$result, $events, $recorder->entries()], JSON_THROW_ON_ERROR));

                $app['config']->set('user-management.temporary_password.expires_after_minutes', null);
                $supplied = $passwords->setTemporaryPassword($account->id, 'supplied-temp-password');
                self::assertTrue($supplied->account->mustChangePassword);
                self::assertNull($supplied->account->temporaryPasswordExpiresAt);
                self::assertNull($supplied->takeGeneratedPassword());
                $override = $passwords->setTemporaryPassword($account->id, 'next-temp-password', false);
                self::assertFalse($override->account->mustChangePassword);
                $hash = LocalUser::findOrFail($account->id)->password;

                $app['config']->set('user-management.temporary_password.expires_after_minutes', -1);
                try {
                    $passwords->setTemporaryPassword($account->id);
                    self::fail('Expected invalid expiry to fail.');
                } catch (LogicException) {
                    self::assertSame($hash, LocalUser::findOrFail($account->id)->password);
                }
                $app['config']->set('user-management.temporary_password.expires_after_minutes', null);
                $db->beginTransaction();
                $rolledBack = $registry->create(new CreateUserData('Rolled back'));
                $discarded = $passwords->setTemporaryPassword($rolledBack->id);
                $db->rollBack();
                self::assertNull($discarded->takeGeneratedPassword());
                self::assertNull(LocalUser::find($rolledBack->id));
                self::assertCount(4, $events);

                $recorder->fail = true;
                try {
                    $passwords->setTemporaryPassword($account->id);
                    self::fail('Audit failure should abort temporary assignment.');
                } catch (RuntimeException $failure) {
                    self::assertSame('fixture audit failure', $failure->getMessage());
                    self::assertSame($hash, LocalUser::findOrFail($account->id)->password);
                }
                $recorder->fail = false;
                $app->make(Gate::class)->define(UserPermissions::PASSWORD_SET_TEMPORARY, static fn () => false);
                try {
                    $db->transaction(function () use ($registry, $passwords): void {
                        $rejected = $registry->create(new CreateUserData('Denied'));
                        $passwords->setTemporaryPassword($rejected->id);
                    });
                    self::fail('Compound provisioning must require both permissions.');
                } catch (AuthorizationException) {
                    self::assertSame(2, LocalUser::count());
                    self::assertCount(4, $recorder->entries());
                    self::assertCount(4, $events);
                }
            } finally {
                Carbon::setTestNow();
            }
        });
    }
}
