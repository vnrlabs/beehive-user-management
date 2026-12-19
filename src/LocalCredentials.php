<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/** @internal Shared native password validation and hashing. */
final readonly class LocalCredentials
{
    public function __construct(
        private PasswordPolicy $policy,
        private Hasher $hash,
        private Factory $validation,
        private Repository $config,
    ) {}

    public function hash(#[SensitiveParameter] string $password): string
    {
        if (! $this->valid($password)) {
            throw new InvalidArgumentException('user-management::users.password_policy');
        }

        return $this->hash->make($password);
    }

    public function verifies(#[SensitiveParameter] string $password, #[SensitiveParameter] ?string $hash): bool
    {
        return $hash !== null && $this->safeLength($password) && $this->hash->check($password, $hash);
    }

    public function generate(): string
    {
        $length = $this->config->get('user-management.temporary_password.generated_length');
        if (! is_int($length) || $length < 1 || $length > 1024 || ($this->bcrypt() && $length > 72)) {
            throw new LogicException('user-management::users.password_generation');
        }

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $password = Str::password($length);
            if ($this->valid($password)) {
                return $password;
            }
        }

        throw new LogicException('user-management::users.password_generation');
    }

    private function valid(#[SensitiveParameter] string $password): bool
    {
        return $this->safeLength($password)
            && $this->validation->make(['password' => $password], ['password' => ['required', $this->policy->rule()]])->passes();
    }

    private function safeLength(#[SensitiveParameter] string $password): bool
    {
        return strlen($password) <= ($this->bcrypt() ? 72 : 4096) && ! str_contains($password, "\0");
    }

    private function bcrypt(): bool
    {
        return $this->config->get('hashing.driver', 'bcrypt') === 'bcrypt';
    }
}
