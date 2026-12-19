<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\UserManagement;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use Throwable;
use VnrLabs\Beehive\PlatformAuditLaravel\AuditPolicy;
use VnrLabs\Beehive\PlatformAuditLaravel\EntityAudit;
use VnrLabs\Beehive\PlatformAuditLaravel\EntitySnapshot;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\AuditContext;
use VnrLabs\Beehive\PlatformContracts\AuditEntryFactory;
use VnrLabs\Beehive\PlatformContracts\AuditRecorder;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformContracts\RequestContext;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;

/** @internal Receives an authorized model inside its caller-owned transaction. */
final readonly class UserJournal
{
    public function __construct(
        private Container $container,
        private Dispatcher $events,
        private UserAccess $access,
        private AuditEntryFactory $entries,
        private EntityAudit $audit,
    ) {}

    /** @param Closure(): void $write */
    public function change(
        Model $user,
        UserChange $action,
        #[SensitiveParameter] array $proposed,
        Closure $write,
        ?AuditPolicy $policy = null,
        array $facts = [],
    ): void {
        $connection = $user->getConnection();
        if ($connection->transactionLevel() < 1) {
            throw new LogicException('user-management::users.transaction_required');
        }

        $before = $policy === null || ! $user->exists ? EntitySnapshot::absent() : EntitySnapshot::capture($user, $policy);
        $planned = [];
        if ($policy !== null) {
            $preview = (clone $user)->forceFill($proposed);
            $planned = $before->changesTo(EntitySnapshot::capture($preview, $policy))->jsonSerialize();
            if ($planned === []) {
                return;
            }
        }
        if (! $this->container->bound(AuditRecorder::class)) {
            throw new LogicException('user-management::users.audit_required');
        }

        $context = $this->context();
        $hookContext = new HookContext(
            $context->operationId, $context->occurredAt, $context->requestId,
            $context->correlationId, $context->actor, $context->tenantId,
        );
        $hooks = $this->container->bound(HookDispatcher::class) ? $this->container->make(HookDispatcher::class) : null;
        $id = $user->getKey();
        $hooks?->doAction('user-management.change.before', $this->arguments($action, $id === null ? null : (string) $id, $planned, $facts), $hookContext);
        $write();

        $id = (string) $user->getKey();
        $builder = $this->entries->create($action->value, 'user', $id, $context)->withMetadata($facts);
        $actual = [];
        if ($policy === null) {
            $entry = $builder->build();
        } else {
            $entry = $this->audit->prepare($builder, $before, EntitySnapshot::capture($user->refresh(), $policy))
                ?? throw new LogicException('user-management::users.change_not_saved');
            $actual = $entry->changes->jsonSerialize();
        }
        $this->audit->record($entry, $this->container->make(AuditRecorder::class));

        $event = $action->event($id, $context->operationId, $facts);
        $arguments = $this->arguments($action, $id, $actual, $facts);
        $connection->afterCommit(function () use ($event, $hooks, $arguments, $hookContext): void {
            $this->notify('event', fn () => $this->events->dispatch($event), $event->action, $event->accountId, $hookContext);
            if ($hooks !== null) {
                $this->notify('after_hook', fn () => $hooks->doAction('user-management.change.after', $arguments, $hookContext), $event->action, $event->accountId, $hookContext);
            }
        });
    }

    private function notify(string $channel, Closure $send, string $action, string $id, HookContext $context): void
    {
        try {
            $send();
        } catch (Throwable) {
            try {
                report(new NotificationFailure([
                    'channel' => $channel, 'action' => $action, 'subjectId' => $id,
                    'operationId' => $context->operationId, 'correlationId' => $context->correlationId?->value,
                ]));
            } catch (Throwable) {
                // Reporting must not interrupt another committed notification or the successful result.
            }
        }
    }

    private function context(): AuditContext
    {
        $trusted = $this->container->bound(AuditContext::class) ? $this->container->make(AuditContext::class) : new AuditContext;
        $request = $this->container->bound(RequestContext::class) ? $this->container->make(RequestContext::class) : null;
        $principal = $this->container->bound(PrincipalContext::class) ? $this->container->make(PrincipalContext::class)->principal() : null;

        return new AuditContext(
            $trusted->occurredAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')),
            $trusted->actor ?? $principal?->actor ?? new ActorReference('user', (string) $this->access->actor()->getAuthIdentifier()),
            $trusted->requestId ?? $request?->requestId(),
            $trusted->correlationId ?? $request?->correlationId(),
            $trusted->operationId ?? (string) Str::uuid(),
            $trusted->tenantId,
            $trusted->effectiveActor,
        );
    }

    private function arguments(UserChange $action, ?string $id, array $changes, array $facts): HookArguments
    {
        return new HookArguments(['action' => $action->value, 'accountId' => $id, 'changes' => $changes, 'facts' => $facts]);
    }
}
