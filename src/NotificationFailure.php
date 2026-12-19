<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use RuntimeException;

/** @internal Reports deliberately exclude the original throwable and its payload. */
final class NotificationFailure extends RuntimeException
{
    public function __construct(private readonly array $safeContext)
    {
        parent::__construct('user-management::users.notification_failed');
    }

    public function context(): array
    {
        return $this->safeContext;
    }
}
