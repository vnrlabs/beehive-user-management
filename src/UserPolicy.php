<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class UserPolicy
{
    public const string ACCOUNT = 'manageLocalAccount';

    public const string CREATE = 'createLocalAccount';

    public const string LIST = 'listLocalAccounts';

    public const string OWN_PASSWORD = 'changeOwnLocalPassword';

    public function manageLocalAccount(Authenticatable $actor, Model $target): bool
    {
        return $target->exists;
    }

    public function createLocalAccount(Authenticatable $actor): bool
    {
        return true;
    }

    public function listLocalAccounts(Authenticatable $actor): bool
    {
        return true;
    }

    public function changeOwnLocalPassword(Authenticatable $actor, Model $target): bool
    {
        return $actor instanceof Model && $actor->is($target);
    }
}
