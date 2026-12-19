<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\PackageIdentityResolver;
use VnrLabs\Beehive\PlatformContracts\PermissionDefinitionFactory;

final class UserManagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $identity = PackageIdentityResolver::fromManifest(__DIR__.'/../composer.json');
        $this->app->when(UserPermissionContributor::class)->needs(PermissionDefinitionFactory::class)
            ->give(static fn () => new PermissionDefinitionFactory($identity));
        $this->app->when(UserJournal::class)->needs(AuditEntryFactory::class)
            ->give(static fn () => new AuditEntryFactory($identity));
        $this->app->tag(UserPermissionContributor::class, 'beehive.permissions');
        $this->mergeConfigFrom(__DIR__.'/../config/user-management.php', 'user-management');
    }

    public function boot(): void
    {
        $this->callAfterResolving(Gate::class, static function (Gate $gate): void {
            foreach ([UserPolicy::ACCOUNT, UserPolicy::CREATE, UserPolicy::LIST, UserPolicy::OWN_PASSWORD] as $ability) {
                if (! $gate->has($ability)) {
                    $gate->define($ability, UserPolicy::class.'@'.$ability);
                }
            }
        });
        if ($this->app->runningInConsole()) {
            $this->commands([ValidateUserSchema::class]);
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'user-management-migrations');
        }
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'user-management');
    }
}
