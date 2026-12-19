<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Database\Connection;
use LogicException;
use SensitiveParameter;

final class TemporaryPasswordResult
{
    private bool $committed = false;

    private function __construct(public readonly UserData $account, #[SensitiveParameter] private ?string $generated) {}

    /** @internal */
    public static function afterCommit(Connection $connection, UserData $account, #[SensitiveParameter] ?string $generated): self
    {
        $result = new self($account, $generated);
        $connection->afterCommit(static function () use ($result): void {
            $result->committed = true;
        });
        $connection->afterRollBack(static function () use ($result): void {
            $result->generated = null;
        });

        return $result;
    }

    /** Returns a generated credential once, after successful outermost commit. */
    public function takeGeneratedPassword(): ?string
    {
        if (! $this->committed) {
            return null;
        }

        $password = $this->generated;
        $this->generated = null;

        return $password;
    }

    public function __serialize(): never
    {
        throw new LogicException('user-management::users.secret_input_serialization');
    }

    public function __debugInfo(): array
    {
        return ['account' => $this->account];
    }

    private function __clone() {}
}
