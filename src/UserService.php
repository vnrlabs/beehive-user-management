<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;

final readonly class UserService
{
    public function __construct(
        private UserAccess $access,
        private UserProfile $profiles,
        private LocalCredentials $credentials,
        private UserJournal $journal,
    ) {}

    public function create(CreateUserData $input): UserData
    {
        $user = $this->access->create();
        $fields = $this->profiles->create($input);
        $password = $input->initialPassword();
        if ($password !== null) {
            $fields['password'] = $this->credentials->hash($password);
        }

        return $user->getConnection()->transaction(function () use ($user, $fields): UserData {
            $this->journal->change($user, UserChange::UserCreated, $fields,
                fn () => $this->profiles->save($user, $fields), $this->profilePolicy(),
                isset($fields['password']) ? ['credential_replaced' => true] : [],
            );

            return UserData::fromModel($user);
        });
    }

    public function update(int|string $id, UpdateUserData $input): UserData
    {
        return $this->changeAccount(UserPermissions::USER_UPDATE, $id, function (Model $user) use ($input): void {
            $fields = $this->profiles->update($input, $user);
            $this->journal->change($user, UserChange::UserUpdated, $fields,
                fn () => $this->profiles->save($user, $fields), $this->profilePolicy(),
            );
        });
    }

    public function activate(int|string $id): UserData
    {
        return $this->setActive($id, true);
    }

    public function deactivate(int|string $id): UserData
    {
        return $this->setActive($id, false);
    }

    public function delete(int|string $id): UserData
    {
        return $this->changeAccount(UserPermissions::USER_DELETE, $id, function (Model $user): void {
            $this->journal->change($user, UserChange::UserDeleted, [], static function () use ($user): void {
                if (! $user->delete()) {
                    throw new LogicException('user-management::users.change_not_saved');
                }
            }, facts: ['deleted' => true, 'active' => (bool) $user->is_active]);
        });
    }

    public function restore(int|string $id): UserData
    {
        return $this->changeAccount(UserPermissions::USER_RESTORE, $id, function (Model $user): void {
            $this->journal->change($user, UserChange::UserRestored, [], static function () use ($user): void {
                if (! $user->forceFill(['is_active' => false])->restore()) {
                    throw new LogicException('user-management::users.change_not_saved');
                }

                $user->refresh();
            }, facts: ['deleted' => false, 'active' => false]);
        }, deleted: true);
    }

    public function verifyEmail(int|string $id): UserData
    {
        return $this->verification($id, 'email', true);
    }

    public function unverifyEmail(int|string $id): UserData
    {
        return $this->verification($id, 'email', false);
    }

    public function verifyMobile(int|string $id): UserData
    {
        return $this->verification($id, 'mobile', true);
    }

    public function unverifyMobile(int|string $id): UserData
    {
        return $this->verification($id, 'mobile', false);
    }

    private function verification(int|string $id, string $identifier, bool $verified): UserData
    {
        $operation = $identifier === 'email' ? UserPermissions::USER_VERIFY_EMAIL : UserPermissions::USER_VERIFY_MOBILE;
        $action = match ([$identifier, $verified]) {
            ['email', true] => UserChange::EmailVerified,
            ['email', false] => UserChange::EmailUnverified,
            ['mobile', true] => UserChange::MobileVerified,
            ['mobile', false] => UserChange::MobileUnverified,
        };
        $column = $identifier.'_verified_at';

        return $this->changeAccount($operation, $id, function (Model $user) use ($identifier, $column, $action, $verified): void {
            if ($verified && ($user->getAttribute($identifier) === null || trim($user->getAttribute($identifier)) === '')) {
                throw new InvalidArgumentException('user-management::users.identifier_missing');
            }
            if (($user->getAttribute($column) !== null) === $verified) {
                return;
            }

            $fields = [$column => $verified ? now('UTC') : null];
            $this->journal->change($user, $action, $fields, fn () => $this->profiles->save($user, $fields),
                new AuditPolicy([$column => $column]), ['verified' => $verified],
            );
        });
    }

    private function setActive(int|string $id, bool $active): UserData
    {
        $operation = $active ? UserPermissions::USER_ACTIVATE : UserPermissions::USER_DEACTIVATE;
        $action = $active ? UserChange::UserActivated : UserChange::UserDeactivated;

        return $this->changeAccount($operation, $id, function (Model $user) use ($active, $action): void {
            $fields = ['is_active' => $active];
            $this->journal->change($user, $action, $fields, fn () => $this->profiles->save($user, $fields),
                new AuditPolicy(['is_active' => 'active']), ['active' => $active],
            );
        });
    }

    /** @param Closure(Model): void $change */
    private function changeAccount(string $operation, int|string $id, Closure $change, bool $deleted = false): UserData
    {
        $query = $this->access->query($operation, $deleted);

        return $query->getModel()->getConnection()->transaction(function () use ($query, $id, $change): UserData {
            $user = $this->access->target($query, $id, lock: true);
            $change($user);

            return UserData::fromModel($user);
        });
    }

    private function profilePolicy(): AuditPolicy
    {
        return new AuditPolicy(
            ['name' => 'name', 'username' => 'username', 'email' => 'email', 'mobile' => 'mobile', 'is_active' => 'active',
                'email_verified_at' => 'email_verified_at', 'mobile_verified_at' => 'mobile_verified_at'],
            ['username' => true, 'email' => true, 'mobile' => true],
        );
    }

    public function get(int|string $id, bool $deleted = false): UserData
    {
        return UserData::fromModel($this->access->target($this->access->query(UserPermissions::USER_READ, $deleted), $id));
    }

    /** @return LengthAwarePaginator<int, UserData> */
    public function list(UserFilters $filters = new UserFilters): LengthAwarePaginator
    {
        $query = $this->access->listing($filters->deleted);
        if ($filters->id !== null) {
            $query->whereKey($filters->id);
        }
        if ($filters->search !== null && trim($filters->search) !== '') {
            $query->where(function (Builder $group) use ($filters): void {
                foreach (['name', 'username', 'email', 'mobile'] as $column) {
                    $this->contains($group, $column, $filters->search, 'or');
                }
            });
        }
        if ($filters->name !== null) {
            $this->contains($query, 'name', $filters->name);
        }
        foreach (['username', 'email', 'mobile'] as $key) {
            $value = $filters->$key;
            if ($value !== null) {
                if ($filters->exactIdentifiers) {
                    $query->where($key, $key === 'mobile' ? trim($value) : mb_strtolower(trim($value)));
                } else {
                    $this->contains($query, $key, $value);
                }
            }
        }
        if ($filters->active !== null) {
            $query->where('is_active', $filters->active);
        }
        foreach (['emailVerified' => 'email_verified_at', 'mobileVerified' => 'mobile_verified_at'] as $flag => $column) {
            if ($filters->$flag !== null) {
                $query->whereNull($column, not: $filters->$flag);
            }
        }
        if ($filters->createdFrom !== null) {
            $query->where('created_at', '>=', $filters->createdFrom->setTimezone(new \DateTimeZone('UTC')));
        }
        if ($filters->createdThrough !== null) {
            $query->where('created_at', '<=', $filters->createdThrough->setTimezone(new \DateTimeZone('UTC')));
        }

        $key = $query->getModel()->getQualifiedKeyName();
        $query->orderBy($filters->sort === 'id' ? $key : $filters->sort, $filters->direction);
        if ($filters->sort !== 'id') {
            $query->orderBy($key);
        }

        return $query->paginate($filters->perPage, page: $filters->page)->through(UserData::fromModel(...));
    }

    private function contains(Builder $query, string $column, string $value, string $boolean = 'and'): void
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($column);
        $pattern = '%'.strtr(mb_strtolower(trim($value)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->whereRaw("lower($wrapped) like ? escape '!'", [$pattern], $boolean);
    }
}
