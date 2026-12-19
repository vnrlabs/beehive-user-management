<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

final class UserPermissions
{
    public const string USER_READ = 'user-management.user.read';

    public const string USER_CREATE = 'user-management.user.create';

    public const string USER_UPDATE = 'user-management.user.update';

    public const string USER_DELETE = 'user-management.user.delete';

    public const string USER_RESTORE = 'user-management.user.restore';

    public const string USER_ACTIVATE = 'user-management.user.activate';

    public const string USER_DEACTIVATE = 'user-management.user.deactivate';

    public const string USER_VERIFY_EMAIL = 'user-management.user.verify-email';

    public const string USER_VERIFY_MOBILE = 'user-management.user.verify-mobile';

    public const string PASSWORD_RESET = 'user-management.password.reset';

    public const string PASSWORD_SET_TEMPORARY = 'user-management.password.set-temporary';

    public const string PASSWORD_CHANGE = 'user-management.password.change';

    public const string AUDIT_READ = 'user-management.audit.read';
}
