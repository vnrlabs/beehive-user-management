<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

final readonly class PasswordService
{
    public function __construct(
        private UserAccess $access,
        private LocalCredentials $credentials,
        private UserJournal $journal,
        private UserProfile $profiles,
        private Repository $config,
    ) {}

    public function resetPassword(int|string $id, #[SensitiveParameter] string $password): UserData
    {
        $query = $this->access->query(UserPermissions::PASSWORD_RESET);

        return $query->getModel()->getConnection()->transaction(function () use ($query, $id, $password): UserData {
            $user = $this->access->target($query, $id, lock: true);
            $this->persist($user, UserChange::UserPasswordReset, $this->credentials->hash($password));

            return UserData::fromModel($user);
        });
    }

    public function changePassword(
        #[SensitiveParameter] string $currentPassword,
        #[SensitiveParameter] string $newPassword,
    ): UserData {
        $query = $this->access->query(UserPermissions::PASSWORD_CHANGE);

        return $query->getModel()->getConnection()->transaction(function () use ($query, $currentPassword, $newPassword): UserData {
            $user = $this->access->ownTarget($query);
            if (! $this->credentials->verifies($currentPassword, $user->getAuthPassword())) {
                throw new InvalidArgumentException('user-management::users.current_password_invalid');
            }

            $this->persist($user, UserChange::UserPasswordChanged, $this->credentials->hash($newPassword));

            return UserData::fromModel($user);
        });
    }

    public function setTemporaryPassword(
        int|string $id,
        #[SensitiveParameter] ?string $password = null,
        ?bool $requireChange = null,
    ): TemporaryPasswordResult {
        $query = $this->access->query(UserPermissions::PASSWORD_SET_TEMPORARY);
        $connection = $query->getModel()->getConnection();

        return $connection->transaction(function () use ($query, $connection, $id, $password, $requireChange): TemporaryPasswordResult {
            $user = $this->access->target($query, $id, lock: true);
            $mustChange = $requireChange ?? $this->config->get('user-management.temporary_password.require_change');
            $expires = $this->config->get('user-management.temporary_password.expires_after_minutes');
            if (! is_bool($mustChange) || ($expires !== null && (! is_int($expires) || $expires <= 0))) {
                throw new LogicException('user-management::users.invalid_temporary_defaults');
            }

            $deadline = $expires === null ? null : DateTimeImmutable::createFromInterface(now('UTC')->addMinutes($expires));
            $generated = $password === null ? $this->credentials->generate() : null;
            $this->persist($user, UserChange::UserTemporaryPasswordAssigned, $this->credentials->hash($password ?? $generated), $mustChange, $deadline);

            return TemporaryPasswordResult::afterCommit($connection, UserData::fromModel($user), $generated);
        });
    }

    private function persist(
        Model $user,
        UserChange $action,
        #[SensitiveParameter] string $hash,
        bool $mustChange = false,
        ?DateTimeInterface $expiresAt = null,
    ): void {
        $fields = [
            'password' => $hash, 'must_change_password' => $mustChange, 'temporary_password_expires_at' => $expiresAt,
        ];
        $this->journal->change($user, $action, [], fn () => $this->profiles->save($user, $fields), facts: [
            'credential_replaced' => true,
            'must_change_password' => $mustChange,
            'temporary_password_expires_at' => $expiresAt?->format(DATE_ATOM),
        ]);
    }
}
