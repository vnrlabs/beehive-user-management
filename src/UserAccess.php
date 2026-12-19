<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** @internal Authorization and scoped target lookup for account operations. */
final readonly class UserAccess
{
    public function __construct(private Gate $gate, private Auth $auth, private UserModel $users, private UserQueryScope $scope) {}

    public function actor(): Authenticatable
    {
        return $this->auth->guard()->user() ?? throw new AuthorizationException;
    }

    public function query(string $operation, bool $deleted = false): Builder
    {
        $this->gate->authorize($operation);
        $query = $this->users->make()->newQuery();
        if ($deleted) {
            $query->onlyTrashed();
        }

        return $this->scope->apply($query, $this->actor(), $operation);
    }

    public function listing(bool $deleted = false): Builder
    {
        $query = $this->query(UserPermissions::USER_READ, $deleted);
        $this->gate->authorize(UserPolicy::LIST, $query->getModel()::class);

        return $query;
    }

    public function create(): Model&Authenticatable
    {
        $this->gate->authorize(UserPermissions::USER_CREATE);
        $model = $this->users->make();
        $this->gate->authorize(UserPolicy::CREATE, $model::class);

        return $model;
    }

    public function target(Builder $query, int|string $id, bool $lock = false): Model&Authenticatable
    {
        $target = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        $this->gate->authorize(UserPolicy::ACCOUNT, $target);

        return $target;
    }

    public function ownTarget(Builder $query): Model&Authenticatable
    {
        $actor = $this->actor();
        $model = $query->getModel();
        if (! $actor instanceof Model || ! is_a($actor, $model::class)
            || $actor->getTable() !== $model->getTable() || $actor->getConnection() !== $model->getConnection()
            || ! $actor->exists || $actor->getRawOriginal($actor->getKeyName()) !== $actor->getKey()) {
            throw new AuthorizationException;
        }

        $target = $query->lockForUpdate()->findOrFail($actor->getKey());
        $this->gate->authorize(UserPolicy::OWN_PASSWORD, $target);

        return $target;
    }
}
