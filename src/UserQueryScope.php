<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

class UserQueryScope
{
    public function apply(Builder $query, Authenticatable $actor, string $operation): Builder
    {
        return $query;
    }
}
