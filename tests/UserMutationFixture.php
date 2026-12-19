<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformContracts\AuditEntry;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\UserManagement\LocalUser;

final class UserMutationFixture
{
    public static function actor(Application $app, string ...$abilities): LocalUser
    {
        $actor = new LocalUser;
        $actor->forceFill(['name' => 'Admin'])->saveOrFail();
        $app['auth']->guard()->setUser($actor);
        $gate = $app->make(Gate::class);
        foreach ($abilities as $ability) {
            $gate->define($ability, static fn (LocalUser $user): bool => $user->is($actor));
        }

        return $actor;
    }

    public static function recorder(Application $app): FixtureUserRecorder
    {
        $db = $app['db']->connection();
        $db->getSchemaBuilder()->create('mutation_audit', static function ($table): void {
            $table->id();
            $table->text('payload');
        });
        $recorder = new FixtureUserRecorder($db);
        $app->instance(AuditRecorder::class, $recorder);

        return $recorder;
    }
}

final class FixtureUserRecorder implements AuditRecorder
{
    public bool $fail = false;

    public function __construct(private readonly Connection $db) {}

    public function record(AuditEntry $entry): void
    {
        $this->db->table('mutation_audit')->insert(['payload' => json_encode($entry, JSON_THROW_ON_ERROR)]);
        if ($this->fail) {
            throw new RuntimeException('fixture audit failure');
        }
    }

    public function entries(): array
    {
        return $this->db->table('mutation_audit')->orderBy('id')->pluck('payload')->map(
            static fn (string $data): array => json_decode($data, true, flags: JSON_THROW_ON_ERROR),
        )->all();
    }
}
