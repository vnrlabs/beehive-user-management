<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\Events\UserPasswordReset;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\PasswordService;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserPolicy;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class PasswordResetTest extends UserHostTestCase
{
    public function test_admin_reset_provisions_local_credentials_and_clears_temporary_state(): void
    {
        $this->inHost(function (Application $app): void {
            UserMutationFixture::actor($app, UserPermissions::PASSWORD_RESET);
            $recorder = UserMutationFixture::recorder($app);
            $service = $app->make(PasswordService::class);
            $events = [];
            $app['events']->listen(UserPasswordReset::class, static function ($event) use (&$events): void {
                $events[] = $event;
            });
            foreach (['old-temporary-secret', null] as $previous) {
                $user = new LocalUser;
                $oldHash = $previous === null ? null : $app['hash']->make($previous);
                $user->forceFill(['name' => 'Member', 'password' => $oldHash, 'must_change_password' => true, 'temporary_password_expires_at' => now()->addHour()])->saveOrFail();
                try {
                    $service->resetPassword($user->id, 'short');
                    self::fail('Expected the native password rule to deny.');
                } catch (InvalidArgumentException) {
                    self::assertSame($oldHash, $user->fresh()->password);
                    self::assertTrue($user->fresh()->must_change_password);
                }

                $secret = 'new-permanent-secret';
                $result = $service->resetPassword($user->id, $secret);
                $hash = $user->fresh()->password;
                self::assertTrue($app['hash']->check($secret, $hash));
                if ($previous !== null) {
                    self::assertFalse($app['hash']->check($previous, $hash));
                }
                self::assertFalse($result->mustChangePassword);
                self::assertNull($result->temporaryPasswordExpiresAt);
                $visible = json_encode([$result, $recorder->entries(), $events], JSON_THROW_ON_ERROR);
                self::assertStringNotContainsString($secret, $visible);
                self::assertStringNotContainsString($hash, $visible);
            }
            self::assertSame(['password.reset', 'password.reset'], array_column($recorder->entries(), 'action'));
            self::assertCount(2, $events);
            $app->make(Gate::class)->define(UserPolicy::ACCOUNT, static fn () => false);
            $this->expectException(AuthorizationException::class);
            $service->resetPassword($user->id, 'second-permanent-secret');
        });
    }
}
