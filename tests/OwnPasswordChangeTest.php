<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\Events\UserPasswordChanged;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\PasswordService;
use VnrLabs\Beehive\UserManagement\UserPermissions;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class OwnPasswordChangeTest extends UserHostTestCase
{
    public function test_own_password_change_requires_grant_and_current_secret_and_clears_temporary_state(): void
    {
        $this->inHost(function (Application $app): void {
            $passwords = $app->make(PasswordService::class);
            $recorder = UserMutationFixture::recorder($app);
            $old = 'previous-temporary-secret';
            $new = 'approved-permanent-secret';
            $this->deny(fn () => $passwords->changePassword($old, $new));
            $owner = UserMutationFixture::actor($app);
            $gate = $app->make(Gate::class);
            $gate->before(static fn () => null);
            $this->deny(fn () => $passwords->changePassword($old, $new));
            $gate->define(UserPermissions::PASSWORD_CHANGE, static fn (LocalUser $actor): bool => $actor->is($owner));
            $this->reject(fn () => $passwords->changePassword($old, $new), 'current_password_invalid');
            $oldHash = $app['hash']->make($old);
            $owner->forceFill([
                'password' => $oldHash, 'must_change_password' => true,
                'temporary_password_expires_at' => now()->addHour(), 'remember_token' => 'existing-token',
            ])->saveOrFail();
            $other = new LocalUser;
            $other->forceFill(['name' => 'Other', 'password' => $oldHash])->saveOrFail();
            $events = [];
            $app['events']->listen(UserPasswordChanged::class, static function (UserPasswordChanged $event) use (&$events): void {
                $events[] = $event;
            });
            $this->reject(fn () => $passwords->changePassword('incorrect', $new), 'current_password_invalid');
            $this->reject(fn () => $passwords->changePassword($old, 'short'), 'password_policy');
            self::assertSame($oldHash, $owner->fresh()->password);
            self::assertTrue($owner->fresh()->must_change_password);
            self::assertSame([], $events);
            self::assertSame([], $recorder->entries());

            $result = $passwords->changePassword($old, $new);
            $hash = $owner->fresh()->password;
            self::assertTrue($app['hash']->check($new, $hash));
            self::assertFalse($app['hash']->check($old, $hash));
            self::assertSame($oldHash, $other->fresh()->password);
            self::assertFalse($result->mustChangePassword);
            self::assertNull($result->temporaryPasswordExpiresAt);
            self::assertSame('existing-token', $owner->fresh()->remember_token);
            self::assertSame(['password.changed'], array_column($recorder->entries(), 'action'));
            self::assertCount(1, $events);
            foreach ([$old, $new, $hash, 'existing-token'] as $secret) {
                self::assertStringNotContainsString($secret, json_encode([$result, $events, $recorder->entries()], JSON_THROW_ON_ERROR));
            }

            $gate->define(UserPermissions::PASSWORD_CHANGE, static fn () => false);
            $this->deny(fn () => $passwords->changePassword($new, $old));
            self::assertSame($hash, $owner->fresh()->password);
            self::assertCount(1, $events);
        });
    }

    private function deny(Closure $call): void
    {
        try {
            $call();
            self::fail('Expected ordinary authorization to deny.');
        } catch (AuthorizationException $failure) {
            self::assertInstanceOf(AuthorizationException::class, $failure);
        }
    }

    private function reject(Closure $call, string $reason): void
    {
        try {
            $call();
            self::fail('Expected invalid credentials to be rejected.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame('user-management::users.'.$reason, $failure->getMessage());
        }
    }
}
