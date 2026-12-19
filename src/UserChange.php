<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

/** @internal */
enum UserChange: string
{
    case UserCreated = 'user.created';

    case UserUpdated = 'user.updated';

    case UserDeleted = 'user.deleted';

    case UserRestored = 'user.restored';

    case UserActivated = 'user.activated';

    case UserDeactivated = 'user.deactivated';

    case EmailVerified = 'user.email-verified';

    case EmailUnverified = 'user.email-unverified';

    case MobileVerified = 'user.mobile-verified';

    case MobileUnverified = 'user.mobile-unverified';

    case UserPasswordReset = 'password.reset';

    case UserTemporaryPasswordAssigned = 'password.temporary-assigned';

    case UserPasswordChanged = 'password.changed';

    public function event(string $subject, string $operationId, array $facts): Events\UserEvent
    {
        return match ($this) {
            self::UserCreated => new Events\UserCreated($subject, $operationId, $this->value, $facts),
            self::UserUpdated => new Events\UserUpdated($subject, $operationId, $this->value, $facts),
            self::UserDeleted => new Events\UserDeleted($subject, $operationId, $this->value, $facts),
            self::UserRestored => new Events\UserRestored($subject, $operationId, $this->value, $facts),
            self::UserActivated => new Events\UserActivated($subject, $operationId, $this->value, $facts),
            self::UserDeactivated => new Events\UserDeactivated($subject, $operationId, $this->value, $facts),
            self::EmailVerified => new Events\UserEmailVerificationChanged($subject, $operationId, $this->value, $facts),
            self::EmailUnverified => new Events\UserEmailVerificationChanged($subject, $operationId, $this->value, $facts),
            self::MobileVerified => new Events\UserMobileVerificationChanged($subject, $operationId, $this->value, $facts),
            self::MobileUnverified => new Events\UserMobileVerificationChanged($subject, $operationId, $this->value, $facts),
            self::UserPasswordReset => new Events\UserPasswordReset($subject, $operationId, $this->value, $facts),
            self::UserTemporaryPasswordAssigned => new Events\UserTemporaryPasswordAssigned($subject, $operationId, $this->value, $facts),
            self::UserPasswordChanged => new Events\UserPasswordChanged($subject, $operationId, $this->value, $facts),
        };
    }
}
