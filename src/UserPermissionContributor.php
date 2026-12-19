<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use VnrLabs\Beehive\PlatformContracts\PermissionContributor;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinitionFactory;

final readonly class UserPermissionContributor implements PermissionContributor
{
    public function __construct(private PermissionDefinitionFactory $factory) {}

    public function permissions(): iterable
    {
        yield $this->factory->fromAbilityKey(UserPermissions::USER_READ, 'user-management::permissions.user_read');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_CREATE, 'user-management::permissions.user_create');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_UPDATE, 'user-management::permissions.user_update');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_DELETE, 'user-management::permissions.user_delete');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_RESTORE, 'user-management::permissions.user_restore');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_ACTIVATE, 'user-management::permissions.user_activate');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_DEACTIVATE, 'user-management::permissions.user_deactivate');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_VERIFY_EMAIL, 'user-management::permissions.user_verify_email');
        yield $this->factory->fromAbilityKey(UserPermissions::USER_VERIFY_MOBILE, 'user-management::permissions.user_verify_mobile');
        yield $this->factory->fromAbilityKey(UserPermissions::PASSWORD_RESET, 'user-management::permissions.password_reset');
        yield $this->factory->fromAbilityKey(UserPermissions::PASSWORD_SET_TEMPORARY, 'user-management::permissions.password_set_temporary');
        yield $this->factory->fromAbilityKey(UserPermissions::PASSWORD_CHANGE, 'user-management::permissions.password_change');
        yield $this->factory->auditRead('user-management::permissions.audit_read');
    }
}
