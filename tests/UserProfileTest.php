<?php

declare(strict_types=1);

use VnrLabs\Beehive\UserManagement\CreateUserData;
use VnrLabs\Beehive\UserManagement\IdentifierConflict;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UpdateUserData;
use VnrLabs\Beehive\UserManagement\UserProfile;

require_once __DIR__.'/UserHostTestCase.php';

final class UserProfileTest extends UserHostTestCase
{
    public function test_identifiers_normalize_and_clear_verification_only_on_change(): void
    {
        $this->inHost(function (): void {
            $profiles = new UserProfile;
            $user = new LocalUser;
            $profiles->save($user, $profiles->create(new CreateUserData('Alice', '  Alice  ', ' Alice@Example.com ', '+91 98765-43210')));
            self::assertSame('alice', $user->username);
            self::assertSame('alice@example.com', $user->email);
            self::assertSame('+919876543210', $user->mobile);
            $user->forceFill(['email_verified_at' => now()])->saveOrFail();
            self::assertSame(['name' => 'New Name'], $profiles->update(new UpdateUserData(name: 'New Name'), $user));
            self::assertSame(['email' => 'alice@example.com'], $profiles->update(new UpdateUserData(email: ' ALICE@example.com '), $user));
            $profiles->save($user, $profiles->update(new UpdateUserData(email: null, username: ' '), $user));
            self::assertNull($user->email_verified_at);
            self::assertNull($user->email);
            self::assertNull($user->username);
            self::assertSame(['name', 'username', 'email', 'mobile'], array_keys(get_object_vars(new UpdateUserData)));
            $this->expectExceptionMessage('user-management::users.invalid_mobile');
            $profiles->create(new CreateUserData('Member', mobile: '9876543210'));
        });
    }

    public function test_database_conflict_maps_to_safe_error_without_raw_values(): void
    {
        $this->inHost(function (): void {
            $profiles = new UserProfile;
            $profiles->save(new LocalUser, $profiles->create(new CreateUserData('Alice', 'alice', 'person@example.com')));
            $profiles->save(new LocalUser, $profiles->create(new CreateUserData('Bob', 'person@example.com', mobile: '+919876543210')));
            foreach ([new CreateUserData('Other', ' ALICE '), new CreateUserData('Other', email: ' PERSON@example.com '), new CreateUserData('Other', mobile: '+91 9876543210')] as $input) {
                try {
                    $profiles->save(new LocalUser, $profiles->create($input));
                    self::fail('Expected authoritative database uniqueness.');
                } catch (IdentifierConflict $failure) {
                    self::assertSame('user-management::users.identifier_conflict', $failure->getMessage());
                    self::assertNull($failure->getPrevious());
                }
            }
            self::assertSame(2, LocalUser::count());
        });
    }
}
