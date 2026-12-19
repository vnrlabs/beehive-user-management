<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Console\Command;
use LogicException;

final class ValidateUserSchema extends Command
{
    protected $signature = 'user-management:schema:validate';

    public function handle(UserModel $users): int
    {
        try {
            $user = $users->make();
        } catch (LogicException $failure) {
            $this->error(__($failure->getMessage()));

            return self::FAILURE;
        }

        $mode = config('user-management.schema.managed_by');
        $schema = $user->getConnection()->getSchemaBuilder();
        $table = $user->getTable();
        if (! in_array($mode, ['package', 'host'], true)
            || ! $schema->hasTable($table)
            || ($mode === 'package' && ($table !== 'users' || ! $schema->hasIndex($table, 'beehive_users_owned_username_unique', 'unique')))) {
            $this->error(__('user-management::users.schema_ownership'));

            return self::FAILURE;
        }

        $columns = array_column($schema->getColumns($table), null, 'name');
        $key = $user->getKeyName();
        $valid = $schema->hasIndex($table, [$key], 'primary')
            && ($columns[$key]['nullable'] ?? true) === false
            && match ($user->getKeyType()) {
                'int', 'integer' => $this->type($columns[$key] ?? [], '/int|serial/'),
                'string' => ! $user->getIncrementing() && $this->type($columns[$key] ?? [], '/char|text|uuid/'),
                default => false,
            };
        if (! $valid) {
            $this->error(__('user-management::users.schema_key'));
        }

        $groups = [
            ['/char|text/', false, ['name']],
            ['/char|text/', true, ['username', 'email', 'mobile', 'password', 'remember_token']],
            ['/date|time/', true, ['email_verified_at', 'mobile_verified_at', 'temporary_password_expires_at', 'deleted_at', 'created_at', 'updated_at']],
            ['/bool|bit|int/', false, ['is_active', 'must_change_password']],
        ];
        foreach ($groups as [$pattern, $nullable, $fields]) {
            foreach ($fields as $field) {
                $column = $columns[$field] ?? [];
                if (! $this->type($column, $pattern) || ($column['nullable'] ?? null) !== $nullable) {
                    $this->error(__('user-management::users.schema_column', ['field' => $field]));
                    $valid = false;
                }
            }
        }
        foreach (['is_active' => ['1', 'true'], 'must_change_password' => ['0', 'false']] as $field => $allowed) {
            $default = strtolower(trim((string) ($columns[$field]['default'] ?? ''), "()' "));
            if (! in_array($default, $allowed, true)) {
                $this->error(__('user-management::users.schema_column', ['field' => $field]));
                $valid = false;
            }
        }
        foreach (['username', 'email', 'mobile'] as $field) {
            if (! $schema->hasIndex($table, [$field], 'unique')) {
                $this->error(__('user-management::users.schema_unique', ['field' => $field]));
                $valid = false;
            }
        }

        return $valid ? self::SUCCESS : self::FAILURE;
    }

    private function type(array $column, string $pattern): bool
    {
        return preg_match($pattern, strtolower($column['type_name'] ?? '')) === 1;
    }
}
