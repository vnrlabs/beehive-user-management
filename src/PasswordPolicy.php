<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public function rule(): Password
    {
        return Password::min(15);
    }
}
