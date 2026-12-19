<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\Events\UserUpdated;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UpdateUserData;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class UserUpdateTest extends UserHostTestCase
{
    public function test_profile_edits_are_partial_clear_changed_verification_and_mask_identifiers(): void
    {
        $this->inHost(function (Application $app): void {
            $actor = UserMutationFixture::actor($app, UserPermissions::USER_UPDATE);
            $recorder = UserMutationFixture::recorder($app);
            $actor->forceFill(['email' => 'old@example.test', 'email_verified_at' => now(), 'password' => 'private-hash'])->saveOrFail();
            $service = $app->make(UserService::class);
            $events = [];
            $app['events']->listen(UserUpdated::class, static function (UserUpdated $event) use (&$events): void {
                $events[] = $event;
            });
            $result = $service->update($actor->id, new UpdateUserData(email: ' OLD@EXAMPLE.TEST '));
            self::assertNotNull($result->emailVerifiedAt);
            self::assertSame([], $recorder->entries());
            $result = $service->update($actor->id, new UpdateUserData(name: 'New name'));
            self::assertSame('old@example.test', $result->email);
            self::assertNotNull($result->emailVerifiedAt);
            $result = $service->update($actor->id, new UpdateUserData(email: null));
            self::assertNull($result->email);
            self::assertNull($result->emailVerifiedAt);
            self::assertSame('private-hash', LocalUser::findOrFail($actor->id)->password);
            self::assertTrue($recorder->entries()[1]['changes'][0]['masked']);
            self::assertStringNotContainsString('old@example.test', json_encode($recorder->entries(), JSON_THROW_ON_ERROR));
            self::assertCount(2, $events);

            $recorder->fail = true;
            try {
                $service->update($actor->id, new UpdateUserData(name: 'Rollback'));
                self::fail('Expected rollback.');
            } catch (RuntimeException) {
                self::assertSame('New name', $actor->fresh()->name);
                self::assertCount(2, $events);
            }
            $app['auth']->forgetGuards();
            $this->expectException(AuthorizationException::class);
            $service->update($actor->id, new UpdateUserData(name: 'Denied'));
        });
    }
}
