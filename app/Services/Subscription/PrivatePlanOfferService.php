<?php

namespace App\Services\Subscription;

use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PrivatePlanOfferService
{
    protected SubscriptionAuditService $auditService;
    protected SubscriptionOwnershipResolver $ownershipResolver;

    public function __construct(
        ?SubscriptionAuditService $auditService = null,
        ?SubscriptionOwnershipResolver $ownershipResolver = null
    ) {
        $this->auditService = $auditService ?? app(SubscriptionAuditService::class);
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
    }

    /**
     * Retrieve all active, unexpired private offers available for redemption by a user.
     * Resolves to the Store Admin / Account Owner.
     */
    public function getAvailableOffersForUser(User $user): Collection
    {
        $owner = $this->ownershipResolver->resolveAccountOwner($user);
        if (! $owner) {
            return collect();
        }

        $now = Carbon::now();

        return PrivatePlanOffer::with(['plan.currency', 'targets'])
            ->where('is_active', true)
            ->where(function ($query) use ($now) {
                $query->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', $now);
            })
            ->where(function ($query) {
                $query->whereNull('max_redemptions')
                    ->orWhereColumn('redemptions_count', '<', 'max_redemptions');
            })
            ->whereHas('targets', function ($query) use ($owner) {
                $query->where('user_id', $owner->id)
                    ->where('status', PrivatePlanTarget::STATUS_AVAILABLE);
            })
            ->get();
    }

    /**
     * Determine whether a specific private offer is currently available for redemption by a user.
     */
    public function isOfferAvailableForUser(PrivatePlanOffer $offer, User $user): bool
    {
        if (! $offer->isAvailable()) {
            return false;
        }

        $owner = $this->ownershipResolver->resolveAccountOwner($user);
        if (! $owner) {
            return false;
        }

        return PrivatePlanTarget::where('offer_id', $offer->id)
            ->where('user_id', $owner->id)
            ->where('status', PrivatePlanTarget::STATUS_AVAILABLE)
            ->exists();
    }

    /**
     * Assign a private offer to target Store Admin / Account Owner users.
     * Validates that all target users are valid Account Owners (Role::ADMIN).
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function assignOfferToTargets(
        PrivatePlanOffer $offer,
        array $userIds,
        User $actor,
        string $reason
    ): array {
        if (empty($userIds)) {
            throw new InvalidArgumentException("At least one target user ID must be provided.");
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException("A valid non-empty reason is mandatory for assigning private offers.");
        }

        $uniqueUserIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        // Validate each target user is an Account Owner (Role::ADMIN)
        $validOwners = User::withoutGlobalScopes()
            ->whereIn('id', $uniqueUserIds)
            ->get()
            ->filter(fn (User $u) => $u->hasRole(Role::ADMIN));

        $validOwnerIds = $validOwners->pluck('id')->all();
        $invalidIds = array_diff($uniqueUserIds, $validOwnerIds);

        if (! empty($invalidIds)) {
            $invalidList = implode(', ', $invalidIds);
            throw new DomainException("Cannot assign private offer to non-Account Owner users: [{$invalidList}]. Private offers can only be assigned to Store Admins (Role::ADMIN).");
        }

        return DB::transaction(function () use ($offer, $validOwners, $actor, $reason) {
            $assignedTargets = [];

            foreach ($validOwners as $owner) {
                $target = PrivatePlanTarget::firstOrCreate(
                    [
                        'offer_id' => $offer->id,
                        'user_id' => $owner->id,
                    ],
                    [
                        'tenant_id' => $owner->tenant_id,
                        'status' => PrivatePlanTarget::STATUS_AVAILABLE,
                        'notes' => $reason,
                    ]
                );

                if ($target->status === PrivatePlanTarget::STATUS_REVOKED) {
                    $target->status = PrivatePlanTarget::STATUS_AVAILABLE;
                    $target->save();
                }

                $assignedTargets[] = $target;
            }

            $this->auditService->record(
                SubscriptionAuditService::ACTION_OFFER_ASSIGNED,
                null,
                null,
                $actor,
                [],
                [
                    'offer_id' => $offer->id,
                    'offer_code' => $offer->offer_code,
                    'assigned_user_ids' => $validOwners->pluck('id')->all(),
                ],
                $reason
            );

            return $assignedTargets;
        });
    }

    /**
     * Revoke a private offer target assignment from an account owner.
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function revokeTarget(
        PrivatePlanOffer $offer,
        int $userId,
        User $actor,
        string $reason
    ): bool {
        if (trim($reason) === '') {
            throw new InvalidArgumentException("A valid non-empty reason is mandatory for revoking private offers.");
        }

        return DB::transaction(function () use ($offer, $userId, $actor, $reason) {
            /** @var PrivatePlanTarget|null $target */
            $target = PrivatePlanTarget::where('offer_id', $offer->id)
                ->where('user_id', $userId)
                ->first();

            if (! $target) {
                return false;
            }

            $previousStatus = $target->status;
            $target->status = PrivatePlanTarget::STATUS_REVOKED;
            $target->save();

            $targetUser = User::withoutGlobalScopes()->find($userId);

            $this->auditService->record(
                SubscriptionAuditService::ACTION_OFFER_REVOKED,
                null,
                $targetUser,
                $actor,
                ['status' => $previousStatus],
                ['status' => PrivatePlanTarget::STATUS_REVOKED],
                $reason,
                ['offer_id' => $offer->id, 'offer_code' => $offer->offer_code]
            );

            return true;
        });
    }
}
