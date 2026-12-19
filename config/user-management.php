<?php

declare(strict_types=1);
use VnrLabs\Beehive\UserManagement\LocalUser;

return [
    'schema' => ['managed_by' => 'package'],
    'temporary_password' => ['generated_length' => 20, 'require_change' => true, 'expires_after_minutes' => null],
    'model' => LocalUser::class,
];
