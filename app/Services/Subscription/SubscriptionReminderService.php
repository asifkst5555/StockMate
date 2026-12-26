<?php

namespace App\Services\Subscription;

use App\Mail\SubscriptionReminderMail;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionReminderLog;
use App\Models\User;
use App\Models\SystemNotification;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SubscriptionReminderService
{
    protected SubscriptionLifecycleService  $lifecycleService;
    protected SubscriptionOwnershipResolver $ownershipResolver;
    protected NotificationService $notificationService;

    public function __construct(
        ?SubscriptionLifecycleService  $lifecycleService = null,
        ?SubscriptionOwnershipResolver $ownershipResolver = null,
        ?NotificationService $notificationService = null
    ) {
        $this->lifecycleService  = $lifecycleService ?? app(SubscriptionLifecycleService::class);
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
        $this->notificationService = $notificationService ?? app(NotificationService::class);
    }

    /**
     * Evaluate all subscriptions and dispatch due reminders.
     * Never mutates subscription records or statuses.
     */
    public function dispatchDueReminders(bool $dryRun = false, ?string $timezone = null): array
    {
        $tz         = $timezone ?: (string) config('subscription.reminder_timezone', config('app.timezone', 'UTC'));
        $now        = Carbon::now($tz);
        $maxRetries = (int) config('subscription.max_reminder_retries', 3);

        $stats = [
            'evaluated' => 0,
            'sent'      => 0,
            'retried'   => 0,
            'failed'    => 0,
            'skipped'   => 0,
            'in_app_sent' => 0,
            'in_app_failed' => 0,
            'in_app_skipped' => 0,
            'dry_run'   => $dryRun,
            'timezone'  => $tz,
        ];

        Subscription::with(['plan', 'user'])
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use ($now, $tz, $maxRetries, $dryRun, &$stats) {
                foreach ($subscriptions as $subscription) {
                    $stats['evaluated']++;

                    $owner = $this->resolveRecipientOwner($subscription);
                    if (! $owner) {
                        $stats['skipped']++;
                        continue;
                    }

                    $stages = $this->determineDueStages($subscription, $now, $tz);
                    if (empty($stages)) {
                        $stats['skipped']++;
                        continue;
                    }

                    foreach ($stages as $stage) {
                        $outcome = $this->processStageForSubscription(
                            $subscription,
                            $owner,
                            $stage,
                            $now,
                            $maxRetries,
                            $dryRun
                        );
                        $stats[$outcome]++;
                        if (! $dryRun) {
                            $inAppOutcome = $this->dispatchInAppStage($subscription, $owner, $stage, $now);
                            $stats['in_app_' . $inAppOutcome]++;
                        }
                    }
                }
            });

        return $stats;
    }

    /**
     * Determine which reminder stages apply to a subscription at $now.
     *
     * @return array<int, string>
     */
    public function determineDueStages(Subscription $subscription, Carbon $now, string $timezone = 'UTC'): array
    {
        $state  = $this->lifecycleService->evaluateLifecycleState($subscription);
        $stages = [];

        if ($state === SubscriptionLifecycleService::STATE_TRIAL && $subscription->trial_ends_at) {
            $trialEnd = Carbon::parse($subscription->trial_ends_at)->setTimezone($timezone);
            if ($trialEnd->gt($now) && $now->floatDiffInDays($trialEnd, false) <= 3) {
                $stages[] = SubscriptionReminderLog::STAGE_TRIAL_ENDING_SOON;
            }
        } elseif ($state === SubscriptionLifecycleService::STATE_ACTIVE && $subscription->end_date) {
            $endDate = Carbon::parse($subscription->end_date)->setTimezone($timezone);
            if ($endDate->gt($now)) {
                $daysLeft = $now->floatDiffInDays($endDate, false);
                if ($daysLeft <= 1) {
                    $stages[] = SubscriptionReminderLog::STAGE_1_DAY_BEFORE;
                } elseif ($daysLeft <= 3) {
                    $stages[] = SubscriptionReminderLog::STAGE_3_DAYS_BEFORE;
                } elseif ($daysLeft <= 5) {
                    $stages[] = SubscriptionReminderLog::STAGE_5_DAYS_BEFORE;
                } elseif ($daysLeft <= 7) {
                    $stages[] = SubscriptionReminderLog::STAGE_7_DAYS_BEFORE;
                }
            }
        } elseif ($state === SubscriptionLifecycleService::STATE_GRACE_PERIOD) {
            $stages[] = SubscriptionReminderLog::STAGE_GRACE_STARTED;

            if ($subscription->grace_period_ends_at) {
                $graceEnd = Carbon::parse($subscription->grace_period_ends_at)->setTimezone($timezone);
                if ($graceEnd->gt($now) && $now->floatDiffInDays($graceEnd, false) <= 1) {
                    $stages[] = SubscriptionReminderLog::STAGE_GRACE_PERIOD_ENDING;
                }
            }
        } elseif ($state === SubscriptionLifecycleService::STATE_EXPIRED && $subscription->end_date) {
            $stages[] = SubscriptionReminderLog::STAGE_ON_EXPIRY;
        } elseif ($state === SubscriptionLifecycleService::STATE_SUSPENDED) {
            $stages[] = SubscriptionReminderLog::STAGE_SUSPENDED;
        } elseif ($state === SubscriptionLifecycleService::STATE_PENDING_PAYMENT) {
            $createdAt = $subscription->created_at
                ? Carbon::parse($subscription->created_at)->setTimezone($timezone)
                : null;
            if ($createdAt && $createdAt->lte($now->copy()->subHours(24))) {
                $stages[] = SubscriptionReminderLog::STAGE_PAYMENT_PENDING;
            }
        }

        return $stages;
    }

    /**
     * Claim deduplication lock in subscription_reminder_logs and deliver email safely.
     * Returns one of: 'sent', 'retried', 'failed', 'skipped'.
     */
    protected function processStageForSubscription(
        Subscription $subscription,
        User $owner,
        string $stage,
        Carbon $now,
        int $maxRetries,
        bool $dryRun
    ): string {
        $channel = SubscriptionReminderLog::CHANNEL_EMAIL;

        if (empty($owner->email)) {
            return 'skipped';
        }

        if ($dryRun) {
            $existing = SubscriptionReminderLog::where('subscription_id', $subscription->id)
                ->where('reminder_stage', $stage)
                ->where('channel', $channel)
                ->first();

            if ($existing && ($existing->status === SubscriptionReminderLog::STATUS_SENT || $existing->attempts >= $maxRetries)) {
                return 'skipped';
            }

            return 'sent';
        }

        $expiryDate = $subscription->end_date ? Carbon::parse($subscription->end_date)->toIso8601String() : null;
        $claim = $this->claimReminderSlot(
            $subscription->id,
            $stage,
            $channel,
            $owner->email,
            $maxRetries,
            $expiryDate
        );

        if ($claim['action'] === 'skip') {
            return 'skipped';
        }

        /** @var SubscriptionReminderLog $log */
        $log     = $claim['log'];
        $isRetry = $claim['action'] === 'retry';
        $payload = $this->buildMailPayload($subscription, $owner, $stage);

        try {
            Mail::to($owner->email)->send(new SubscriptionReminderMail($payload));

            $log->update([
                'status'     => SubscriptionReminderLog::STATUS_SENT,
                'sent_at'    => $now,
                'last_error' => null,
                'meta'       => array_merge((array) ($log->meta ?? []), [
                    'plan_id'   => $subscription->plan_id,
                    'timezone'  => $now->timezoneName,
                    'expiry_date' => $subscription->end_date ? Carbon::parse($subscription->end_date)->toIso8601String() : null,
                ]),
            ]);

            return $isRetry ? 'retried' : 'sent';
        } catch (\Throwable $e) {
            Log::warning('Subscription reminder email delivery failed', [
                'subscription_id' => $subscription->id,
                'reminder_stage'  => $stage,
                'attempts'        => $log->attempts,
                'error'           => $e->getMessage(),
            ]);

            $finalStatus = $log->attempts >= $maxRetries
                ? SubscriptionReminderLog::STATUS_FAILED
                : SubscriptionReminderLog::STATUS_PENDING_RETRY;

            $log->update([
                'status'     => $finalStatus,
                'last_error' => Str::limit($e->getMessage(), 500),
            ]);

            return 'failed';
        }
    }

    /**
     * Atomically claim or lock a (subscription_id, reminder_stage, channel) row.
     * Prevents concurrent scheduled workers from sending duplicate reminders.
     */
    protected function claimReminderSlot(
        int $subscriptionId,
        string $stage,
        string $channel,
        string $recipientEmail,
        int $maxRetries,
        ?string $expiryDate
    ): array {
        try {
            return DB::transaction(function () use ($subscriptionId, $stage, $channel, $recipientEmail, $maxRetries, $expiryDate) {
                $existing = SubscriptionReminderLog::where('subscription_id', $subscriptionId)
                    ->where('reminder_stage', $stage)
                    ->where('channel', $channel)
                    ->lockForUpdate()
                    ->first();

                if (! $existing) {
                    $log = SubscriptionReminderLog::create([
                        'subscription_id' => $subscriptionId,
                        'reminder_stage'  => $stage,
                        'channel'         => $channel,
                        'sent_to'         => $recipientEmail,
                        'status'          => SubscriptionReminderLog::STATUS_PENDING_RETRY,
                        'attempts'        => 1,
                        'meta'            => ['expiry_date' => $expiryDate],
                    ]);

                    return ['action' => 'send', 'log' => $log];
                }

                $existingExpiry = data_get($existing->meta, 'expiry_date');
                if ($existingExpiry !== $expiryDate) {
                    $existing->update([
                        'sent_to' => $recipientEmail,
                        'status' => SubscriptionReminderLog::STATUS_PENDING_RETRY,
                        'attempts' => 1,
                        'sent_at' => null,
                        'last_error' => null,
                        'meta' => array_merge((array) ($existing->meta ?? []), ['expiry_date' => $expiryDate]),
                    ]);

                    return ['action' => 'send', 'log' => $existing->fresh()];
                }

                if ($existing->status === SubscriptionReminderLog::STATUS_SENT) {
                    return ['action' => 'skip', 'log' => $existing];
                }

                if ($existing->attempts >= $maxRetries) {
                    return ['action' => 'skip', 'log' => $existing];
                }

                $existing->update([
                    'attempts' => $existing->attempts + 1,
                    'sent_to'  => $recipientEmail,
                ]);

                return ['action' => 'retry', 'log' => $existing->fresh()];
            });
        } catch (QueryException $e) {
            // Unique constraint (sub_reminder_dedup_unique) caught concurrent insert race
            return ['action' => 'skip', 'log' => null];
        }
    }

    protected function dispatchInAppStage(
        Subscription $subscription,
        User $owner,
        string $stage,
        Carbon $now
    ): string {
        $expiryDate = $subscription->end_date ? Carbon::parse($subscription->end_date)->toIso8601String() : null;
        $claim = $this->claimReminderSlot(
            $subscription->id,
            $stage,
            SubscriptionReminderLog::CHANNEL_IN_APP,
            (string) $owner->id,
            1,
            $expiryDate
        );

        if ($claim['action'] === 'skip') {
            return 'skipped';
        }

        /** @var SubscriptionReminderLog $log */
        $log = $claim['log'];
        $payload = $this->buildMailPayload($subscription, $owner, $stage);

        [$type, $priority] = match ($stage) {
            SubscriptionReminderLog::STAGE_ON_EXPIRY,
            SubscriptionReminderLog::STAGE_SUSPENDED => [SystemNotification::TYPE_SUBSCRIPTION_EXPIRED, SystemNotification::PRIORITY_CRITICAL],
            SubscriptionReminderLog::STAGE_GRACE_STARTED,
            SubscriptionReminderLog::STAGE_GRACE_PERIOD_ENDING => [SystemNotification::TYPE_SUBSCRIPTION_GRACE, SystemNotification::PRIORITY_HIGH],
            default => [SystemNotification::TYPE_SUBSCRIPTION_EXPIRING, SystemNotification::PRIORITY_HIGH],
        };

        $created = $this->notificationService->createAndDeliver([
            'recipient_user_ids' => [$owner->id],
            'tenant_id' => $owner->tenant_id,
            'subscription_id' => $subscription->id,
            'category' => SystemNotification::CATEGORY_SUBSCRIPTION,
            'event_type' => $type,
            'type' => $type,
            'priority' => $priority,
            'title' => $payload['headline'],
            'message' => implode(' ', $payload['body_lines']),
            'action_url' => $payload['portal_url'],
            'entity_type' => 'subscription',
            'entity_id' => $subscription->id,
            'dedupe_key' => 'subscription:' . $subscription->id . ':' . $stage . ':' . ($expiryDate ?: 'none'),
            'dedupe_minutes' => 10080,
            'data' => [
                'stage' => $stage,
                'expires_at' => $payload['expires_at'],
                'plan_name' => $payload['plan_name'],
            ],
        ]);

        if ($created->isEmpty()) {
            $log->update([
                'status' => SubscriptionReminderLog::STATUS_FAILED,
                'last_error' => 'In-app notification was not created by NotificationService.',
            ]);
            return 'failed';
        }

        $log->update([
            'status' => SubscriptionReminderLog::STATUS_SENT,
            'sent_at' => $now,
            'last_error' => null,
        ]);

        return 'sent';
    }

    protected function resolveRecipientOwner(Subscription $subscription): ?User
    {
        $user = $subscription->user;
        if (! $user) {
            $user = User::withoutGlobalScopes()->find($subscription->user_id);
        }
        if (! $user || $user->hasRole(Role::SUPER_ADMIN)) {
            return null;
        }

        return $this->ownershipResolver->resolveAccountOwner($user);
    }

    /**
     * Build safe email payload (never includes card numbers, gateway secrets, or tokens).
     */
    protected function buildMailPayload(Subscription $subscription, User $owner, string $stage): array
    {
        $planName   = $subscription->plan?->name ?? 'Subscription Plan';
        $ownerName  = trim(($owner->first_name ?? '') . ' ' . ($owner->last_name ?? '')) ?: 'Account Owner';
        $portalUrl  = rtrim((string) config('app.url'), '/') . '/user/manage-subscription/portal';
        $expiresAt  = $subscription->end_date ? Carbon::parse($subscription->end_date)->toDateString() : null;
        $graceEnds  = $subscription->grace_period_ends_at ? Carbon::parse($subscription->grace_period_ends_at)->toDateString() : null;

        [$subject, $headline, $lines] = match ($stage) {
            SubscriptionReminderLog::STAGE_TRIAL_ENDING_SOON => [
                'Your StockMate Free Trial Is Ending Soon',
                'Free Trial Ending Soon',
                ['Your free trial period is ending soon. Choose a subscription plan to continue uninterrupted access.'],
            ],
            SubscriptionReminderLog::STAGE_7_DAYS_BEFORE,
            SubscriptionReminderLog::STAGE_5_DAYS_BEFORE,
            SubscriptionReminderLog::STAGE_3_DAYS_BEFORE,
            SubscriptionReminderLog::STAGE_1_DAY_BEFORE => [
                'Your StockMate Subscription Is Expiring Soon',
                'Subscription Expiring Soon',
                ['Your current subscription will expire soon. Please renew to avoid service interruption.'],
            ],
            SubscriptionReminderLog::STAGE_GRACE_STARTED => [
                'Grace Period Started for Your StockMate Subscription',
                'Grace Period Active',
                ['Your subscription has expired and entered the grace period. Please renew before the grace period ends.'],
            ],
            SubscriptionReminderLog::STAGE_GRACE_PERIOD_ENDING => [
                'Your StockMate Grace Period Is Ending Soon',
                'Grace Period Ending Soon',
                ['Your grace period will end within 24 hours. Renew now to retain full write access.'],
            ],
            SubscriptionReminderLog::STAGE_ON_EXPIRY => [
                'Your StockMate Subscription Has Expired',
                'Subscription Expired',
                ['Your subscription has expired. Renew your plan in the Subscription Portal to restore full access.'],
            ],
            SubscriptionReminderLog::STAGE_SUSPENDED => [
                'Your StockMate Subscription Is Suspended',
                'Subscription Suspended',
                ['Your subscription is currently suspended. Please review your account or contact support.'],
            ],
            SubscriptionReminderLog::STAGE_PAYMENT_PENDING => [
                'Pending Subscription Payment Reminder',
                'Payment Review Pending',
                ['Your subscription renewal request is currently pending payment confirmation or approval.'],
            ],
            default => [
                'StockMate Subscription Reminder',
                'Subscription Notice',
                ['Please check your subscription status in the Subscription Portal.'],
            ],
        };

        return [
            'stage'         => $stage,
            'subject'       => $subject,
            'headline'      => $headline,
            'owner_name'    => $ownerName,
            'plan_name'     => $planName,
            'body_lines'    => $lines,
            'portal_url'    => $portalUrl,
            'expires_at'    => $expiresAt,
            'grace_ends_at' => $graceEnds,
        ];
    }
}
