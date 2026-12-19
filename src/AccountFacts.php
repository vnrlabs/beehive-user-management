<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

final readonly class AccountFacts
{
    private function __construct(
        public bool $active,
        public bool $deleted,
        public bool $emailVerified,
        public bool $mobileVerified,
        public bool $mustChangePassword,
        public ?DateTimeImmutable $temporaryPasswordExpiresAt,
        public bool $temporaryPasswordExpired,
    ) {}

    /** Read facts from an account the host has already resolved through a trusted path. */
    public static function fromAccount(Model&Authenticatable $account): self
    {
        $deadline = self::temporaryDeadline($account);

        return new self(
            (bool) $account->getAttribute('is_active'),
            $account->trashed(),
            $account->getAttribute('email_verified_at') !== null,
            $account->getAttribute('mobile_verified_at') !== null,
            (bool) $account->getAttribute('must_change_password'),
            $deadline,
            $deadline !== null && now('UTC')->greaterThanOrEqualTo($deadline),
        );
    }

    /** @internal The temporary deadline is written in UTC. */
    public static function temporaryDeadline(Model $account): ?DateTimeImmutable
    {
        $deadline = $account->getAttributes()['temporary_password_expires_at'] ?? null;
        $utc = new DateTimeZone('UTC');

        return match (true) {
            $deadline instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($deadline)->setTimezone($utc),
            $deadline !== null => (new DateTimeImmutable($deadline, $utc))->setTimezone($utc),
            default => null,
        };
    }
}
