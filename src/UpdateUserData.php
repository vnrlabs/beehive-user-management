<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

final readonly class UpdateUserData
{
    public function __construct(
        public string|Omitted $name = Omitted::Field,
        public string|Omitted|null $username = Omitted::Field,
        public string|Omitted|null $email = Omitted::Field,
        public string|Omitted|null $mobile = Omitted::Field,
    ) {}
}
