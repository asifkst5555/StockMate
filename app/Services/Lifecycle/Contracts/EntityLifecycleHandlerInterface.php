<?php

namespace App\Services\Lifecycle\Contracts;

use App\Models\User;
use App\Services\Lifecycle\LifecycleResult;
use Illuminate\Database\Eloquent\Model;

interface EntityLifecycleHandlerInterface
{
    /**
     * Canonical entity type key(s) handled (e.g. 'product', 'sale').
     *
     * @return array<int, string>
     */
    public function entityTypes(): array;

    /**
     * Resolve the target model strictly within the actor's authorized tenant/store scope.
     */
    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model;

    /**
     * Inspect dependencies and return eligibility flags + structured dependency report.
     */
    public function inspect(string $entityType, Model $record, User $actor): array;

    /**
     * Authorize the actor for the given lifecycle action (permission + SaaS plan feature + scope).
     * Throw AuthorizationException if denied.
     */
    public function authorize(string $entityType, Model $record, string $action, User $actor): void;

    /**
     * Execute the lifecycle action inside an active DB transaction.
     */
    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult;
}
