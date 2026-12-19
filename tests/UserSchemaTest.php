<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UserModel;

require_once __DIR__.'/UserHostTestCase.php';

final class UserSchemaTest extends UserHostTestCase
{
    public function test_local_users_have_nullable_unique_identifiers_and_hidden_credentials(): void
    {
        $this->inHost(function (): void {
            $create = static fn (array $data) => (new LocalUser)->forceFill(['name' => 'Member'] + $data)->saveOrFail();
            $create([]);
            $create([]);
            $user = LocalUser::query()->firstOrFail();
            self::assertSame(0, app(Kernel::class)->call('user-management:schema:validate'));
            self::assertTrue($user->is_active);
            self::assertFalse($user->must_change_password);
            self::assertNotNull($user->getKey());
            self::assertNotNull($user->created_at);
            foreach (['username', 'email', 'mobile', 'password', 'email_verified_at', 'mobile_verified_at', 'temporary_password_expires_at'] as $field) {
                self::assertNull($user->getAttribute($field));
            }
            $data = ['username' => 'alice', 'email' => 'alice@example.test', 'mobile' => '+15551234567'];
            $create($data + ['password' => 'fixture-hash', 'remember_token' => 'fixture-token']);
            $account = LocalUser::query()->where('username', 'alice')->firstOrFail();
            self::assertSame('Member', $account->toArray()['name']);
            self::assertArrayNotHasKey('password', $account->toArray());
            self::assertArrayNotHasKey('remember_token', $account->toArray());
            self::assertTrue($account->delete());
            self::assertNull(LocalUser::find($account->id));
            self::assertSame('alice', LocalUser::onlyTrashed()->findOrFail($account->id)->username);
            foreach ($data as $key => $value) {
                try {
                    $create([$key => $value]);
                    self::fail('Expected the identifier constraint to reject duplication.');
                } catch (UniqueConstraintViolationException) {
                    self::assertSame(3, LocalUser::withTrashed()->count());
                }
            }
        });
    }

    public function test_host_can_supply_a_model_and_its_own_string_key_schema(): void
    {
        $this->inHost(function (Application $app): void {
            $app['db']->connection()->getSchemaBuilder()->create('host_accounts', static function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->boolean('must_change_password')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
            $app['config']->set('user-management.model', StringKeyAccount::class);
            $kernel = $app->make(Kernel::class);
            $migration = require __DIR__.'/../database/migrations/2026_12_12_000000_create_local_users.php';
            try {
                $migration->up();
                self::fail('An existing table must not be silently adopted.');
            } catch (LogicException $failure) {
                self::assertSame('user-management::users.schema_ownership', $failure->getMessage());
            }
            $app['config']->set('user-management.schema.managed_by', 'host');
            self::assertSame(1, $kernel->call('user-management:schema:validate'));
            self::assertStringContainsString('account column email', $kernel->output());
            $app['db']->connection()->getSchemaBuilder()->table('host_accounts', static function (Blueprint $table): void {
                $table->string('username')->nullable()->unique();
                $table->string('email')->nullable()->unique();
                $table->string('mobile', 16)->nullable()->unique();
                $table->string('password')->nullable();
                $table->rememberToken();
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamp('mobile_verified_at')->nullable();
                $table->timestamp('temporary_password_expires_at')->nullable();
                $table->string('host_extra')->nullable();
            });
            self::assertSame(0, $kernel->call('user-management:schema:validate'));
            $model = $app->make(UserModel::class)->make();
            $model->forceFill(['id' => 'member-a', 'name' => 'Existing member'])->saveOrFail();
            $model->forceFill(['host_extra' => 'preserved'])->saveOrFail();
            $migration->up();
            $migration->down();
            self::assertSame('preserved', $model->fresh()->host_extra);
            self::assertSame('member-a', $model->fresh()->getKey());
            self::assertSame(0, LocalUser::count());
        });
    }
}

final class StringKeyAccount extends LocalUser
{
    protected $table = 'host_accounts';

    protected $keyType = 'string';

    public $incrementing = false;
}
