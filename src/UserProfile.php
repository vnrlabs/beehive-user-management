<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/** @internal */
final class UserProfile
{
    public function create(CreateUserData $input): array
    {
        return $this->fields(new UpdateUserData($input->name, $input->username, $input->email, $input->mobile)) + ['is_active' => $input->active];
    }

    public function update(UpdateUserData $input, Model $user): array
    {
        $fields = $this->fields($input);
        foreach (['email', 'mobile'] as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] !== $this->identifier($key, $user->getAttribute($key))) {
                $fields[$key.'_verified_at'] = null;
            }
        }

        return $fields;
    }

    public function save(Model $user, #[SensitiveParameter] array $fields): void
    {
        try {
            if (! $user->forceFill($fields)->save()) {
                throw new LogicException('user-management::users.change_not_saved');
            }
        } catch (UniqueConstraintViolationException) {
            throw new IdentifierConflict;
        } catch (QueryException $failure) {
            if (array_key_exists('password', $fields)) {
                throw new LogicException('user-management::users.change_not_saved');
            }

            throw $failure;
        }
    }

    private function fields(UpdateUserData $input): array
    {
        $fields = [];
        if ($input->name !== Omitted::Field) {
            $name = trim($input->name);
            if ($name === '' || mb_strlen($name) > 255) {
                throw new InvalidArgumentException('user-management::users.invalid_name');
            }
            $fields['name'] = $name;
        }

        foreach (['username', 'email', 'mobile'] as $key) {
            if ($input->$key !== Omitted::Field) {
                $fields[$key] = $this->identifier($key, $input->$key);
            }
        }

        return $fields;
    }

    private function identifier(string $key, ?string $value): ?string
    {
        if ($value === null || ($value = trim($value)) === '') {
            return null;
        }

        if ($key === 'mobile') {
            $value = str_replace([' ', '-', '(', ')', '.'], '', $value);
            if (! preg_match('/\A\+[1-9][0-9]{1,14}\z/', $value)) {
                throw new InvalidArgumentException('user-management::users.invalid_mobile');
            }

            return $value;
        }

        $value = mb_strtolower($value);
        if (mb_strlen($value) > 255 || ($key === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false)) {
            throw new InvalidArgumentException('user-management::users.invalid_'.$key);
        }

        return $value;
    }
}
