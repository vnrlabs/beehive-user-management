<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use SensitiveParameter;

final readonly class CreateUserData
{
    public function __construct(
        public string $name,
        public ?string $username = null,
        public ?string $email = null,
        public ?string $mobile = null,
        public bool $active = true,
        #[SensitiveParameter] private ?string $password = null,
    ) {}

    public function initialPassword(): ?string
    {
        return $this->password;
    }

    public function __debugInfo(): array
    {
        return [];
    }

    public function __serialize(): never
    {
        throw new \LogicException('user-management::users.secret_input_serialization');
    }
}
