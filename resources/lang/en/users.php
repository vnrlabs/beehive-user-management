<?php

declare(strict_types=1);

return [
    'current_password_invalid' => 'The current password could not be verified.',
    'invalid_temporary_defaults' => 'Configure a valid temporary password change flag and a positive expiry duration or no expiry.',
    'identifier_missing' => 'Supply the corresponding account identifier before verifying it.',
    'notification_failed' => 'A notification could not be delivered after the account change committed.',
    'transaction_required' => 'Account changes require a compatible database transaction.',
    'audit_required' => 'Configure a compatible audit recorder before changing an account.',
    'schema_ownership' => 'Verify schema ownership. Use explicit host-managed mode for an existing host accounts table.',
    'schema_key' => 'Configure a compatible account primary key.',
    'schema_column' => 'Update the type, nullability or default of the account column :field.',
    'schema_unique' => 'Add an independent unique constraint on :field.',
    'invalid_filters' => 'Review the account filters, sort order and page limits.',
    'password_policy' => 'The password does not satisfy the configured policy.',
    'password_generation' => 'The configured rules could not generate a valid temporary password.',
    'identifier_conflict' => 'A supplied identifier is already in use.',
    'invalid_name' => 'Enter an account name of up to 255 characters.',
    'invalid_username' => 'Enter a username of up to 255 characters.',
    'invalid_email' => 'Enter a valid email address.',
    'invalid_mobile' => 'Enter an international number including its country code.',
    'change_not_saved' => 'The account change could not be saved.',
    'secret_input_serialization' => 'Account provisioning inputs cannot be serialized.',
    'invalid_model' => 'Configure a compatible local account model.',
];
