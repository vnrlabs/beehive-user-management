<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mode = config('user-management.schema.managed_by');
        if ($mode === 'host') {
            return;
        }
        if ($mode !== 'package' || Schema::hasTable('users')) {
            throw new LogicException('user-management::users.schema_ownership');
        }

        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique('beehive_users_owned_username_unique');
            $table->string('email')->nullable()->unique();
            $table->string('mobile', 16)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('temporary_password_expires_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (config('user-management.schema.managed_by') === 'package'
            && Schema::hasTable('users') && Schema::hasIndex('users', 'beehive_users_owned_username_unique', 'unique')) {
            Schema::drop('users');
        }
    }
};
