<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use RuntimeException;

final class IdentifierConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('user-management::users.identifier_conflict');
    }
}
