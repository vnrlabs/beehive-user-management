<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

final readonly class UserData
{
    public function __construct(
        public int|string $id,
        public string $name,
        public ?string $username,
        public ?string $email,
        public ?string $mobile,
        public bool $active,
        public ?string $emailVerifiedAt,
        public ?string $mobileVerifiedAt,
        public bool $mustChangePassword,
        public ?string $temporaryPasswordExpiresAt,
        public ?string $createdAt,
        public ?string $deletedAt,
        public ?string $updatedAt = null,
    ) {}

    /** @internal */
    public static function fromModel(Model $user): self
    {
        return new self(
            $user->getKey(), $user->name, $user->username, $user->email, $user->mobile, (bool) $user->is_active,
            self::date($user->email_verified_at), self::date($user->mobile_verified_at), (bool) $user->must_change_password,
            self::date(AccountFacts::temporaryDeadline($user)), self::date($user->created_at), self::date($user->deleted_at), self::date($user->updated_at),
        );
    }

    private static function date(DateTimeInterface|string|null $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
    }
}
