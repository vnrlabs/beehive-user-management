<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\AccountFacts;
use VnrLabs\Beehive\UserManagement\Events\UserActivated;
use VnrLabs\Beehive\UserManagement\Events\UserDeactivated;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class UserActivationTest extends UserHostTestCase
{
    public function test_activation_transitions_are_idempotent_preserve_fields_and_roll_back_on_audit_failure(): void
    {
        $this->inHost(function (Application $app): void {
            $user = UserMutationFixture::actor($app, UserPermissions::USER_ACTIVATE, UserPermissions::USER_DEACTIVATE);
            $user->forceFill(['email' => 'user@example.test', 'email_verified_at' => now(), 'password' => 'fixture-hash'])->saveOrFail();
            $recorder = UserMutationFixture::recorder($app);
            $events = [];
            $app['events']->listen([UserActivated::class, UserDeactivated::class], static function ($event) use (&$events): void {
                $events[] = $event;
            });
            $service = $app->make(UserService::class);
            self::assertFalse($service->deactivate($user->id)->active);
            self::assertFalse($service->deactivate($user->id)->active);
            self::assertFalse(AccountFacts::fromAccount($user->fresh())->active);
            self::assertCount(1, $events);
            $recorder->fail = true;
            try {
                $service->activate($user->id);
                self::fail('Required audit must prevent an unaudited activation.');
            } catch (RuntimeException $failure) {
                self::assertSame('fixture audit failure', $failure->getMessage());
                self::assertFalse($user->fresh()->is_active);
            }
            $recorder->fail = false;
            self::assertTrue($service->activate($user->id)->active);
            self::assertTrue($service->activate($user->id)->active);
            self::assertSame('user@example.test', $user->fresh()->email);
            self::assertNotNull($user->fresh()->email_verified_at);
            self::assertSame('fixture-hash', $user->fresh()->password);
            self::assertSame(['user.deactivated', 'user.activated'], array_column($recorder->entries(), 'action'));
            self::assertCount(2, $events);
        });
    }
}
