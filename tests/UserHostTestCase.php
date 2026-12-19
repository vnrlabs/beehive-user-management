<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\BootProviders;
use PHPUnit\Framework\TestCase;

abstract class UserHostTestCase extends TestCase
{
    protected function inHost(Closure $test): void
    {
        $app = Application::configure(getcwd())->withExceptions()->create();
        $app->beforeBootstrapping(BootProviders::class, static function (Application $app): void {
            $app['config']->set([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => ':memory:',
                'hashing.bcrypt.rounds' => 4,
            ]);
        });
        try {
            $app->make(Kernel::class)->bootstrap();
            $migration = require __DIR__.'/../database/migrations/2026_12_12_000000_create_local_users.php';
            $migration->up();
            $test($app);
        } finally {
            restore_exception_handler();
            restore_error_handler();
        }
    }
}
