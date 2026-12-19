<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/** @internal */
final readonly class UserModel
{
    public function __construct(private Repository $config) {}

    public function make(): Model&Authenticatable
    {
        $class = $this->config->get('user-management.model');
        if (! is_string($class) || ! is_subclass_of($class, Model::class)
            || ! is_a($class, Authenticatable::class, true)
            || ! in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            throw new LogicException('user-management::users.invalid_model');
        }

        return new $class;
    }
}
