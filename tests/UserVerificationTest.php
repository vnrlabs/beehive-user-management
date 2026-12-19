<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\Events\UserEmailVerificationChanged;
use VnrLabs\Beehive\UserManagement\Events\UserMobileVerificationChanged;
use VnrLabs\Beehive\UserManagement\UpdateUserData;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class UserVerificationTest extends UserHostTestCase
{
    public function test_email_and_mobile_verification_are_independent_and_idempotent(): void
    {
        $this->inHost(function (Application $app): void {
            $user = UserMutationFixture::actor($app, UserPermissions::USER_VERIFY_EMAIL, UserPermissions::USER_VERIFY_MOBILE, UserPermissions::USER_UPDATE);
            $recorder = UserMutationFixture::recorder($app);
            $service = $app->make(UserService::class);
            $events = [];
            $app['events']->listen([UserEmailVerificationChanged::class, UserMobileVerificationChanged::class], static function ($event) use (&$events): void {
                $events[] = $event;
            });
            try {
                $service->verifyEmail($user->id);
                self::fail('Missing identifier must fail.');
            } catch (InvalidArgumentException $failure) {
                self::assertSame('user-management::users.identifier_missing', $failure->getMessage());
                self::assertSame([], $recorder->entries());
            }
            $user->forceFill(['email' => 'original@example.test', 'mobile' => '+919876543210'])->saveOrFail();
            self::assertNotNull($service->verifyEmail($user->id)->emailVerifiedAt);
            self::assertNull($user->fresh()->mobile_verified_at);
            self::assertNotNull($service->verifyMobile($user->id)->mobileVerifiedAt);
            $service->verifyMobile($user->id);
            $same = $service->update($user->id, new UpdateUserData(email: ' ORIGINAL@EXAMPLE.TEST '));
            self::assertNotNull($same->emailVerifiedAt);
            $unverified = $service->unverifyEmail($user->id);
            self::assertNull($unverified->emailVerifiedAt);
            self::assertNotNull($unverified->mobileVerifiedAt);
            self::assertNull($service->update($user->id, new UpdateUserData(mobile: '+919876543211'))->mobileVerifiedAt);
            self::assertSame(['user.email-verified', 'user.mobile-verified', 'user.email-unverified', 'user.updated'], array_column($recorder->entries(), 'action'));
            self::assertCount(3, $events);
            $app->make(Gate::class)->define(UserPermissions::USER_VERIFY_EMAIL, static fn () => false);
            $this->expectException(AuthorizationException::class);
            $service->verifyEmail($user->id);
        });
    }
}
