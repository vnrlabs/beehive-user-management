<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class UserFilters
{
    public function __construct(
        public int|string|null $id = null,
        public ?string $search = null,
        public ?string $name = null,
        public ?string $username = null,
        public ?string $email = null,
        public ?string $mobile = null,
        public bool $exactIdentifiers = false,
        public ?bool $active = null,
        public ?bool $emailVerified = null,
        public ?bool $mobileVerified = null,
        public ?DateTimeImmutable $createdFrom = null,
        public ?DateTimeImmutable $createdThrough = null,
        public bool $deleted = false,
        public string $sort = 'name',
        public string $direction = 'asc',
        public int $perPage = 25,
        public int $page = 1,
    ) {
        if (! in_array($sort, ['id', 'name', 'username', 'email', 'mobile', 'created_at'], true)
            || ! in_array($direction, ['asc', 'desc'], true)
            || $perPage < 1 || $perPage > 100 || $page < 1
            || ($createdFrom !== null && $createdThrough !== null && $createdFrom > $createdThrough)) {
            throw new InvalidArgumentException('user-management::users.invalid_filters');
        }
    }
}
