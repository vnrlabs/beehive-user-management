<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;
use VnrLabs\Beehive\UserManagement\Events\UserDeactivated;
use VnrLabs\Beehive\UserManagement\Events\UserPasswordReset;
use VnrLabs\Beehive\UserManagement\Events\UserUpdated;
use VnrLabs\Beehive\UserManagement\LocalUser;
use VnrLabs\Beehive\UserManagement\NotificationFailure;
use VnrLabs\Beehive\UserManagement\UserChange;
use VnrLabs\Beehive\UserManagement\UserJournal;

require_once __DIR__.'/UserHostTestCase.php';

final class UserJournalTest extends UserHostTestCase
{
    public function test_journal_commits_safe_attributed_changes_then_attempts_both_notifications(): void
    {
        $this->inHost(function (Application $app): void {
            $user = new LocalUser;
            $user->forceFill(['name' => 'Operator', 'email' => 'initial@example.test', 'password' => 'private-hash'])->saveOrFail();
            $app['auth']->guard()->setUser($user);
            $db = $user->getConnection();
            $db->getSchemaBuilder()->create('test_audit', static fn ($table) => $table->text('payload'));
            $recorder = new class($db) implements AuditRecorder
            {
                public bool $fail = false;

                public function __construct(private Connection $db) {}

                public function record(AuditEntry $entry): void
                {
                    $this->db->table('test_audit')->insert(['payload' => json_encode($entry, JSON_THROW_ON_ERROR)]);
                    if ($this->fail) {
                        throw new RuntimeException('recorder failure');
                    }
                }
            };
            $hooks = new class implements HookDispatcher
            {
                public array $calls = [];

                public bool $veto = false;

                public function doAction(string $name, ?HookArguments $arguments = null, ?HookContext $context = null): void
                {
                    $this->calls[] = [$name, $arguments->all()];
                    if ($name === 'user-management.change.after' || $this->veto) {
                        throw new RuntimeException('private-hook-data');
                    }
                }

                public function applyFilters(string $name, mixed $value, ?HookArguments $arguments = null, ?HookContext $context = null): mixed
                {
                    return $value;
                }
            };
            $app->instance(AuditRecorder::class, $recorder);
            $app->instance(HookDispatcher::class, $hooks);
            $reports = [];
            $reportFailure = false;
            $events = [];
            $app->make(ExceptionHandler::class)->reportable(static function (NotificationFailure $failure) use (&$reports, &$reportFailure): bool {
                $reports[] = $failure;
                if ($reportFailure) {
                    throw new RuntimeException('reporter failure');
                }

                return false;
            });
            $app['events']->listen(UserUpdated::class, static function (UserUpdated $event) use (&$events, $hooks): never {
                $events[] = [$event, count($hooks->calls)];
                throw new RuntimeException('private-event-data');
            });

            $journal = $app->make(UserJournal::class);
            $policy = new AuditPolicy(['email' => 'email'], ['email' => true]);
            $edit = static function (string $email) use ($db, $journal, $user, $policy): void {
                $db->transaction(static function () use ($journal, $user, $policy, $email): void {
                    $user->refresh();
                    $journal->change($user, UserChange::UserUpdated, ['email' => $email], static fn () => $user->forceFill(['email' => $email])->saveOrFail(), $policy);
                });
            };

            $db->beginTransaction();
            $edit('changed@example.test');
            self::assertCount(1, $hooks->calls);
            self::assertSame([], $events);
            $db->commit();
            self::assertSame(1, $events[0][1]);
            self::assertCount(2, $hooks->calls);
            self::assertSame(['event', 'after_hook'], array_map(static fn ($failure) => $failure->context()['channel'], $reports));
            self::assertNull($reports[0]->getPrevious());
            self::assertSame('changed@example.test', $user->fresh()->email);
            $payload = $db->table('test_audit')->value('payload');
            self::assertSame('vnrlabs/user-management', json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['packageName']);
            self::assertStringContainsString('[MASKED]', $payload);
            $safe = $payload.json_encode([$events, $hooks->calls], JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('@example.test', $safe);
            self::assertStringNotContainsString('private-hash', $safe);
            $edit('changed@example.test');
            self::assertCount(2, $hooks->calls);

            $db->beginTransaction();
            $edit('rolled-back@example.test');
            $db->rollBack();
            self::assertCount(1, $events);

            foreach (['hook', 'recorder', 'missing'] as $failure) {
                $hooks->veto = $failure === 'hook';
                $recorder->fail = $failure === 'recorder';
                if ($failure === 'missing') {
                    $app->offsetUnset(AuditRecorder::class);
                }
                try {
                    $edit('failed@example.test');
                    self::fail('A pre-commit failure must not succeed.');
                } catch (RuntimeException|LogicException) {
                    self::assertSame('changed@example.test', $user->fresh()->email);
                    self::assertSame(1, $db->table('test_audit')->count());
                    self::assertCount(1, $events);
                }
            }

            $app->instance(AuditRecorder::class, $recorder);
            $app->offsetUnset(HookDispatcher::class);
            $later = [];
            $app['events']->listen(UserDeactivated::class, static function () use (&$later): never {
                $later[] = 'deactivated';
                throw new RuntimeException('private-event-data');
            });
            $app['events']->listen(UserPasswordReset::class, static function () use (&$later): void {
                $later[] = 'password-reset';
            });
            $reportFailure = true;
            $db->transaction(function () use ($journal, $user, &$later): void {
                $journal->change($user->refresh(), UserChange::UserDeactivated, ['is_active' => false], static fn () => $user->forceFill(['is_active' => false])->saveOrFail(), new AuditPolicy(['is_active' => 'active']));
                $journal->change($user, UserChange::UserPasswordReset, [], static fn () => null, facts: ['credential_replaced' => true]);
                self::assertSame([], $later);
            });
            self::assertSame(['deactivated', 'password-reset'], $later);
            self::assertFalse($user->fresh()->is_active);
            self::assertSame(3, $db->table('test_audit')->count());
        });
    }
}
