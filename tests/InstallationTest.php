<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Bootstrap\BootProviders;
use PHPUnit\Framework\TestCase;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\UserManagement\UserManagementServiceProvider;

final class InstallationTest extends TestCase
{
    public function test_package_boots_without_writes_or_replacing_host_authentication(): void
    {
        self::assertTrue(InstalledVersions::isInstalled('vnrlabs/platform-audit-laravel'));
        foreach (['vnrlabs/identity', 'vnrlabs/access-control', 'vnrlabs/platform-foundation', 'vnrlabs/ui-shell', 'vnrlabs/platform-hooks-laravel', 'vnrlabs/platform-audit-database', 'laravel/sanctum', 'spatie/laravel-permission'] as $optional) {
            self::assertFalse(InstalledVersions::isInstalled($optional));
        }

        for ($boot = 0; $boot < 2; $boot++) {
            $app = Application::configure(getcwd())->create();
            $app->beforeBootstrapping(BootProviders::class, static function (Application $app): void {
                $app['config']->set('user-management.model', HostAccount::class);
                $app['config']->set('auth.providers.users.model', HostAccount::class);
                $app['config']->set('database.default', 'sqlite');
                $app['config']->set('database.connections.sqlite.database', ':memory:');
            });
            try {
                $app->make(Kernel::class)->bootstrap();
                self::assertNotNull($app->getProvider(UserManagementServiceProvider::class));
                self::assertSame(HostAccount::class, $app['config']->get('user-management.model'));
                self::assertSame(HostAccount::class, $app['config']->get('auth.providers.users.model'));
                self::assertSame('Configure a compatible local account model.', $app['translator']->get('user-management::users.invalid_model'));
                self::assertSame([], $app['db']->connection()->getSchemaBuilder()->getTableListing());
                self::assertFalse($app->bound(AuditRecorder::class));
            } finally {
                restore_exception_handler();
                restore_error_handler();
            }
        }
    }
}

final class HostAccount extends User {}
