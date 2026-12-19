<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LocalUser extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use SoftDeletes;

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true, 'must_change_password' => false];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'email_verified_at' => 'immutable_datetime',
            'mobile_verified_at' => 'immutable_datetime',
            'temporary_password_expires_at' => 'immutable_datetime',
        ];
    }
}
