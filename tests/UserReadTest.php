<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\UserFilters;
use VnrLabs\Beehive\UserManagement\UserPermissions;
use VnrLabs\Beehive\UserManagement\UserQueryScope;
use VnrLabs\Beehive\UserManagement\UserService;

require_once __DIR__.'/UserHostTestCase.php';

final class UserReadTest extends UserHostTestCase
{
    public function test_scoped_reads_apply_filters_sorting_pagination_and_deleted_scope(): void
    {
        $this->inHost(function (Application $app): void {
            $make = static function (array $fields): LocalUser {
                $user = new LocalUser;
                $user->forceFill($fields)->saveOrFail();

                return $user;
            };
            $actor = $make(['name' => 'Operator']);
            $visible = $make([
                'name' => 'Match', 'username' => 'username-abc', 'email' => 'email@example.test', 'mobile' => '+919876543210',
                'email_verified_at' => now(), 'created_at' => '2026-12-12 12:00:00', 'password' => 'private-hash', 'remember_token' => 'private-token',
            ]);
            $deleted = $make(['name' => 'Archived']);
            $deleted->delete();
            $hidden = $make(['name' => 'Match Unscoped']);
            $app->instance(UserQueryScope::class, new class($hidden->id) extends UserQueryScope
            {
                public function __construct(private int $hidden) {}

                public function apply(Builder $query, Authenticatable $actor, string $operation): Builder
                {
                    return $query->whereKeyNot($this->hidden);
                }
            });
            $service = $app->make(UserService::class);
            $gate = $app->make(Gate::class);
            foreach ([null, $actor] as $principal) {
                if ($principal !== null) {
                    $app['auth']->guard()->setUser($principal);
                }
                try {
                    $service->get($visible->id);
                    self::fail('Expected the missing grant to deny.');
                } catch (AuthorizationException) {
                    self::assertTrue(true);
                }
            }
            $gate->define(UserPermissions::USER_READ, static fn (LocalUser $actor): bool => true);
            foreach (['match', 'USERNAME-ABC', 'email@example', '9876543210'] as $term) {
                $page = $service->list(new UserFilters(search: $term, sort: 'id', direction: 'desc', perPage: 1));
                self::assertSame(1, $page->total());
                self::assertSame($visible->id, $page->items()[0]->id);
            }
            $page = $service->list(new UserFilters(email: 'EMAIL@example.test', exactIdentifiers: true, active: true, emailVerified: true, mobileVerified: false, createdFrom: new DateTimeImmutable('2026-12-12T12:00:00Z')));
            self::assertSame(1, $page->total());
            self::assertSame(2, $service->list()->total());
            self::assertSame($deleted->id, $service->list(new UserFilters(deleted: true))->items()[0]->id);
            self::assertSame($deleted->id, $service->get($deleted->id, deleted: true)->id);
            $json = json_encode($service->get($visible->id), JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('private-hash', $json);
            self::assertStringNotContainsString('private-token', $json);

            try {
                $service->get($hidden->id);
                self::fail('Expected a scoped lookup to exclude the hidden record.');
            } catch (ModelNotFoundException) {
                self::assertSame(0, $service->list(new UserFilters(id: $hidden->id))->total());
            }

            $this->expectExceptionMessage('user-management::users.invalid_filters');
            new UserFilters(sort: 'password');
        });
    }
}
