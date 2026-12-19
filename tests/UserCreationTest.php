<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\CreateUserData;
use VnrLabs\Beehive\UserManagement\Events\UserCreated;
use VnrLabs\Beehive\UserManagement\IdentifierConflict;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';
require_once __DIR__.'/UserMutationFixture.php';

final class UserCreationTest extends UserHostTestCase
{
    public function test_create_is_authorized_safe_audited_and_transactional(): void
    {
        $this->inHost(function (Application $app): void {
            $service = $app->make(UserService::class);
            $recorder = UserMutationFixture::recorder($app);
            try {
                $service->create(new CreateUserData('Denied'));
                self::fail('Expected creation authorization.');
            } catch (AuthorizationException) {
                self::assertSame(0, LocalUser::count());
            }
            UserMutationFixture::actor($app, UserPermissions::USER_CREATE);
            $events = [];
            $app['events']->listen(UserCreated::class, static function (UserCreated $event) use (&$events): void {
                $events[] = $event;
            });

            $minimal = $service->create(new CreateUserData('Basic'));
            self::assertTrue($minimal->active);
            self::assertNull($minimal->username);
            self::assertNull($minimal->emailVerifiedAt);
            self::assertNull(LocalUser::findOrFail($minimal->id)->password);

            $secret = 'permanent-password';
            $db = $app['db']->connection();
            $db->beginTransaction();
            $seeded = $service->create(new CreateUserData('Seeded', email: ' User@Example.test ', active: false, password: $secret));
            self::assertCount(1, $events);
            $db->commit();
            self::assertCount(2, $events);
            self::assertSame((string) $seeded->id, $events[1]->accountId);
            self::assertFalse($seeded->active);
            self::assertSame('user@example.test', $seeded->email);
            $hash = LocalUser::findOrFail($seeded->id)->password;
            self::assertTrue($app['hash']->check($secret, $hash));
            $entries = $recorder->entries();
            self::assertSame(['user.created', 'user.created'], array_column($entries, 'action'));
            self::assertSame(['credential_replaced' => true], $entries[1]['metadata']);
            $safe = json_encode([$entries, $events], JSON_THROW_ON_ERROR);
            foreach ([$secret, $hash, 'user@example.test'] as $private) {
                self::assertStringNotContainsString($private, $safe);
            }

            foreach ([new CreateUserData('Invalid', password: 'short'), new CreateUserData('Duplicate', email: 'user@example.test')] as $invalid) {
                try {
                    $service->create($invalid);
                    self::fail('Expected invalid creation to fail.');
                } catch (InvalidArgumentException|IdentifierConflict) {
                    self::assertCount(2, $events);
                }
            }

            $recorder->fail = true;
            try {
                $service->create(new CreateUserData('Rollback'));
                self::fail('Expected audit failure to roll back.');
            } catch (RuntimeException $failure) {
                self::assertSame('fixture audit failure', $failure->getMessage());
                self::assertCount(2, $recorder->entries());
                self::assertSame(3, LocalUser::count());
                self::assertCount(2, $events);
            }
        });
    }
}
