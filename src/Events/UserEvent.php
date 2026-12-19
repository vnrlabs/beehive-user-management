<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement\Events;

abstract readonly class UserEvent
{
    /** @param array<string, bool|string|null> $facts */
    public function __construct(
        public string $accountId,
        public string $operationId,
        public string $action,
        public array $facts,
    ) {}
}
