<?php

namespace App\Repositories;

use App\Models\Plan;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserStore;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SubscriptionRepository
 */
class SubscriptionRepository extends BaseRepository
{
    protected $fieldSearchable = [
        'transaction_id',
        'plan_amount',
        'payable_amount',
        'plan_frequency',
        'status',
    ];

    /**
     * {@inheritDoc}
     */
    public function getFieldsSearchable()
    {
        return $this->fieldSearchable;
    }

    /**
     * {@inheritDoc}
     */
    public function model()
    {
        return Subscription::class;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getActiveSubscriptions($perPage)
    {
        return $this->where('status', Subscription::ACTIVE)->with('plan.currency')->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Server-side Super Admin subscription search, multi-filter, sorting, and status counts.
     *
     * @return array{paginator: \Illuminate\Contracts\Pagination\LengthAwarePaginator, status_counts: array<string, int>, plans: array<int, array<string, mixed>>}
     */
    public function searchAdminSubscriptions(array $filters, int $perPage = 10): array
    {
        $tz = config('app.timezone', 'UTC') ?: 'UTC';
        $nowSql = Carbon::now($tz)->format('Y-m-d H:i:s');

        $baseQuery = $this->buildAdminSubscriptionQuery($filters, false, $nowSql);
        $statusCounts = $this->computeAdminStatusCounts(clone $baseQuery, $nowSql);

        $filteredQuery = $this->buildAdminSubscriptionQuery($filters, true, $nowSql)
            ->with([
                'plan.currency',
                'transaction',
                'user' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'first_name', 'last_name', 'email', 'phone'),
            ]);

        $allowedSorts = ['id', 'created_at', 'start_date', 'end_date', 'payable_amount', 'status'];
        $sortBy = in_array($filters['sort_by'] ?? '', $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $paginator = $filteredQuery
            ->orderBy("subscriptions.{$sortBy}", $sortDir)
            ->orderByDesc('subscriptions.id')
            ->paginate($perPage);

        $plans = Plan::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])
            ->all();

        return [
            'paginator' => $paginator,
            'status_counts' => $statusCounts,
            'plans' => $plans,
        ];
    }

    private function buildAdminSubscriptionQuery(array $filters, bool $includeStatusFilter, string $nowSql)
    {
        $query = Subscription::query();

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $lowerSearch = mb_strtolower($search);

            $matchingPaymentTypes = [];
            foreach (Subscription::PAYMENT_TYPES as $typeCode => $typeLabel) {
                if (str_contains(mb_strtolower($typeLabel), $lowerSearch)) {
                    $matchingPaymentTypes[] = $typeCode;
                }
            }

            $matchingEffectiveStatuses = [];
            foreach ([
                'ACTIVE' => ['active'],
                'TRIAL' => ['trial', 'free trial'],
                'GRACE_PERIOD' => ['grace', 'grace period'],
                'EXPIRED' => ['expired'],
                'SUSPENDED' => ['suspended', 'inactive'],
                'CANCELLED' => ['cancelled', 'canceled', 'revoked', 'rejected'],
                'PENDING_PAYMENT' => ['pending', 'pending payment'],
            ] as $stateKey => $keywords) {
                foreach ($keywords as $kw) {
                    if (str_contains($kw, $lowerSearch)) {
                        $matchingEffectiveStatuses[] = $stateKey;
                        break;
                    }
                }
            }

            $query->where(function ($q) use ($like, $search, $matchingPaymentTypes, $matchingEffectiveStatuses, $nowSql) {
                $q->whereRaw('CAST(subscriptions.id AS CHAR) LIKE ?', [$like])
                    ->orWhereRaw('CAST(subscriptions.user_id AS CHAR) LIKE ?', [$like])
                    ->orWhereRaw('CAST(subscriptions.plan_id AS CHAR) LIKE ?', [$like])
                    ->orWhereRaw('CAST(subscriptions.transaction_id AS CHAR) LIKE ?', [$like])
                    ->orWhere('subscriptions.notes', 'like', $like)
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->withoutGlobalScopes()
                            ->where(function ($uInner) use ($like) {
                                $uInner->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like])
                                    ->orWhere('email', 'like', $like)
                                    ->orWhere('phone', 'like', $like);
                            });
                    })
                    ->orWhereHas('plan', function ($pq) use ($like) {
                        $pq->where('name', 'like', $like);
                    })
                    ->orWhereHas('transaction', function ($tq) use ($like) {
                        $tq->where('transaction_id', 'like', $like)
                            ->orWhere('provider_payment_intent_id', 'like', $like);
                    });

                if (ctype_digit($search)) {
                    $num = (int) $search;
                    $q->orWhere('subscriptions.id', $num)
                        ->orWhere('subscriptions.user_id', $num)
                        ->orWhere('subscriptions.plan_id', $num);
                }

                if (! empty($matchingPaymentTypes)) {
                    $q->orWhereIn('subscriptions.payment_type', $matchingPaymentTypes);
                }

                foreach ($matchingEffectiveStatuses as $stateKey) {
                    $q->orWhereRaw('(' . $this->effectiveStatusConditionSql($stateKey, $nowSql) . ')');
                }
            });
        }

        if ($includeStatusFilter && ! empty($filters['effective_status']) && $filters['effective_status'] !== 'ALL') {
            $sql = $this->effectiveStatusConditionSql((string) $filters['effective_status'], $nowSql);
            $query->whereRaw("({$sql})");
        }

        if (! empty($filters['plan_id'])) {
            $query->where('subscriptions.plan_id', (int) $filters['plan_id']);
        }

        if (isset($filters['payment_type']) && $filters['payment_type'] !== '' && $filters['payment_type'] !== null) {
            $query->where('subscriptions.payment_type', (int) $filters['payment_type']);
        }

        if (! empty($filters['start_date_from'])) {
            $query->whereDate('subscriptions.start_date', '>=', $filters['start_date_from']);
        }
        if (! empty($filters['start_date_to'])) {
            $query->whereDate('subscriptions.start_date', '<=', $filters['start_date_to']);
        }

        if (! empty($filters['end_date_from'])) {
            $query->whereDate('subscriptions.end_date', '>=', $filters['end_date_from']);
        }
        if (! empty($filters['end_date_to'])) {
            $query->whereDate('subscriptions.end_date', '<=', $filters['end_date_to']);
        }

        if (! empty($filters['created_from'])) {
            $query->whereDate('subscriptions.created_at', '>=', $filters['created_from']);
        }
        if (! empty($filters['created_to'])) {
            $query->whereDate('subscriptions.created_at', '<=', $filters['created_to']);
        }

        if (isset($filters['min_amount']) && $filters['min_amount'] !== '' && $filters['min_amount'] !== null) {
            $query->where('subscriptions.payable_amount', '>=', (float) $filters['min_amount']);
        }
        if (isset($filters['max_amount']) && $filters['max_amount'] !== '' && $filters['max_amount'] !== null) {
            $query->where('subscriptions.payable_amount', '<=', (float) $filters['max_amount']);
        }

        if (($filters['billing_type'] ?? '') === 'free') {
            $query->where(function ($q) {
                $q->where('subscriptions.payable_amount', '<=', 0)
                    ->orWhere('subscriptions.payment_type', Subscription::TYPE_FREE);
            });
        } elseif (($filters['billing_type'] ?? '') === 'paid') {
            $query->where('subscriptions.payable_amount', '>', 0)
                ->where('subscriptions.payment_type', '!=', Subscription::TYPE_FREE);
        }

        if (($filters['trial_filter'] ?? '') === 'trial') {
            $query->whereNotNull('subscriptions.trial_ends_at');
        } elseif (($filters['trial_filter'] ?? '') === 'non_trial') {
            $query->whereNull('subscriptions.trial_ends_at');
        }

        if (($filters['grace_filter'] ?? '') === 'in_grace') {
            $query->whereRaw('(' . $this->effectiveStatusConditionSql('GRACE_PERIOD', $nowSql) . ')');
        } elseif (($filters['grace_filter'] ?? '') === 'has_grace') {
            $query->whereNotNull('subscriptions.grace_period_ends_at');
        }

        if (! empty($filters['user_id'])) {
            $query->where('subscriptions.user_id', (int) $filters['user_id']);
        }

        if (! empty($filters['store_id'])) {
            $storeId = (int) $filters['store_id'];
            $query->where(function ($q) use ($storeId) {
                $q->whereIn('subscriptions.user_id', Store::where('id', $storeId)->select('user_id'))
                    ->orWhereIn('subscriptions.user_id', UserStore::where('store_id', $storeId)->select('user_id'));
            });
        }

        return $query;
    }

    private function computeAdminStatusCounts($baseQuery, string $nowSql): array
    {
        $states = [
            'ACTIVE',
            'TRIAL',
            'GRACE_PERIOD',
            'EXPIRED',
            'SUSPENDED',
            'CANCELLED',
            'PENDING_PAYMENT',
        ];

        $selectParts = ['COUNT(*) AS ALL_COUNT'];
        foreach ($states as $state) {
            $cond = $this->effectiveStatusConditionSql($state, $nowSql);
            $selectParts[] = "SUM(CASE WHEN ({$cond}) THEN 1 ELSE 0 END) AS {$state}_COUNT";
        }

        $row = $baseQuery->selectRaw(implode(', ', $selectParts))->first();

        $counts = ['ALL' => (int) ($row->ALL_COUNT ?? 0)];
        foreach ($states as $state) {
            $prop = "{$state}_COUNT";
            $counts[$state] = (int) ($row->{$prop} ?? 0);
        }

        return $counts;
    }

    private function effectiveBoundarySql(string $column): string
    {
        return "CASE WHEN TIME({$column}) = '00:00:00' THEN CONCAT(DATE({$column}), ' 23:59:59') ELSE {$column} END";
    }

    private function effectiveStatusConditionSql(string $state, string $nowSql): string
    {
        $quotedNow = DB::getPdo()->quote($nowSql);
        $endBound = $this->effectiveBoundarySql('subscriptions.end_date');
        $trialBound = $this->effectiveBoundarySql('subscriptions.trial_ends_at');
        $graceBound = $this->effectiveBoundarySql('subscriptions.grace_period_ends_at');

        $activeStatus = Subscription::ACTIVE;
        $inactiveStatus = Subscription::INACTIVE;
        $pendingStatus = Subscription::PENDING;
        $rejectedStatus = Subscription::REJECTED;

        return match ($state) {
            'CANCELLED' => "subscriptions.status = {$rejectedStatus}",
            'PENDING_PAYMENT' => "subscriptions.status = {$pendingStatus}",
            'SUSPENDED' => "subscriptions.status = {$inactiveStatus} AND (subscriptions.end_date IS NULL OR {$quotedNow} <= ({$endBound}))",
            'TRIAL' => "subscriptions.status = {$activeStatus} AND subscriptions.is_paid = 0 AND subscriptions.trial_ends_at IS NOT NULL AND {$quotedNow} <= ({$trialBound})",
            'ACTIVE' => "subscriptions.status = {$activeStatus} AND NOT (subscriptions.is_paid = 0 AND subscriptions.trial_ends_at IS NOT NULL AND {$quotedNow} <= ({$trialBound})) AND subscriptions.end_date IS NOT NULL AND {$quotedNow} <= ({$endBound})",
            'GRACE_PERIOD' => "subscriptions.status = {$activeStatus} AND NOT (subscriptions.is_paid = 0 AND subscriptions.trial_ends_at IS NOT NULL AND {$quotedNow} <= ({$trialBound})) AND (subscriptions.end_date IS NULL OR {$quotedNow} > ({$endBound})) AND subscriptions.grace_period_ends_at IS NOT NULL AND {$quotedNow} <= ({$graceBound})",
            'EXPIRED' => "(subscriptions.status = {$activeStatus} AND NOT (subscriptions.is_paid = 0 AND subscriptions.trial_ends_at IS NOT NULL AND {$quotedNow} <= ({$trialBound})) AND (subscriptions.end_date IS NULL OR {$quotedNow} > ({$endBound})) AND (subscriptions.grace_period_ends_at IS NULL OR {$quotedNow} > ({$graceBound}))) OR (subscriptions.status = {$inactiveStatus} AND subscriptions.end_date IS NOT NULL AND {$quotedNow} > ({$endBound}))",
            default => '1 = 0',
        };
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getManualSubscriptions($perPage)
    {
        return $this->where('payment_type', Subscription::TYPE_MANUAL)->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getUserSubscriptions($perPage)
    {
        return $this->where('user_id', Auth::id())->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Authoritative server-side pricing & proration calculation from DB records.
     * Never trusts client-submitted amounts or discounts.
     *
     * @return array{plan_price: float, remaining_balance: float, payable_amount: float, currency_code: string}
     */
    public static function calculatePayableAmount(Plan $plan, int $userId): array
    {
        $planPrice = round((float) $plan->price, 2);
        if ($planPrice < 0) {
            throw new UnprocessableEntityHttpException('Invalid plan price.');
        }

        $remainingBalance = 0.0;
        $currentSubscription = Subscription::where('user_id', $userId)
            ->where('status', Subscription::ACTIVE)
            ->first();

        if (! empty($currentSubscription) && ! $currentSubscription->isExpired()) {
            $start = Carbon::parse($currentSubscription->start_date);
            $end = Carbon::parse($currentSubscription->end_date);
            $totalDays = max(1, (int) $start->diffInDays($end));
            $usedDays = max(0, (int) round(abs(Carbon::now()->diffInDays($start))));
            $perDayPrice = round(((float) $currentSubscription->plan_amount) / $totalDays, 2);
            $remainingBalance = max(0.0, round(((float) $currentSubscription->plan_amount) - ($perDayPrice * $usedDays), 2));
        }

        $payableAmount = max(0.0, round($planPrice - $remainingBalance, 2));
        $currencyCode = strtoupper($plan->currency->code ?? 'USD');

        return [
            'plan_price' => $planPrice,
            'remaining_balance' => $remainingBalance,
            'payable_amount' => $payableAmount,
            'currency_code' => $currencyCode,
        ];
    }

    public static function createSubscription($data)
    {
        try {
            DB::beginTransaction();

            $plan = Plan::find($data['plan_id'] ?? null);
            if (! $plan) {
                throw new NotFoundHttpException('Plan not found.');
            }

            $user_id = isset($data['user_id']) ? (int) $data['user_id'] : (int) Auth::id();
            if ($user_id <= 0) {
                throw new UnprocessableEntityHttpException('Valid user is required.');
            }

            $notes = $data['notes'] ?? null;
            $attachment = $data['attachment'] ?? null;
            $paymentType = isset($data['payment_type']) ? (int) $data['payment_type'] : null;
            $transactionId = $data['transaction_id'] ?? null;
            $storeIds = $data['stores'] ?? null;
            $offerId = isset($data['offer_id']) ? (int) $data['offer_id'] : null;
            $offerPayableAmount = isset($data['offer_payable_amount']) ? (float) $data['offer_payable_amount'] : null;
            $isTrustedGateway = (bool) ($data['verified_gateway_payment'] ?? false);
            $isAdminAssigned = (bool) ($data['admin_assigned'] ?? false);

            $gatewayTypes = [
                Subscription::TYPE_STRIPE,
                Subscription::TYPE_PAYPAL,
                Subscription::TYPE_RAZORPAY,
                Subscription::TYPE_PAYSTACK,
            ];

            // Lock existing active subscriptions for this user to prevent concurrent duplicate activation
            $currentSubscription = Subscription::where('user_id', $user_id)
                ->where('status', Subscription::ACTIVE)
                ->lockForUpdate()
                ->first();

            // SEC-A3: Free plan eligibility & duplicate Free activation handling
            $effectiveFreePrice = ($offerId !== null && $offerPayableAmount !== null) ? $offerPayableAmount : (float) $plan->price;
            if ($paymentType === Subscription::TYPE_FREE && ! $isAdminAssigned) {
                if ($effectiveFreePrice > 0) {
                    throw new UnprocessableEntityHttpException('Paid plans cannot be activated as free subscriptions.');
                }
                if ($currentSubscription
                    && (int) $currentSubscription->plan_id === (int) $plan->id
                    && ! $currentSubscription->isExpired()) {
                    DB::commit();

                    return $currentSubscription;
                }
            }

            // SEC-A3: Gateway subscriptions require server-verified payment & unused PAID transaction owned by user
            if (in_array($paymentType, $gatewayTypes, true)) {
                if (! $isTrustedGateway || empty($transactionId)) {
                    throw new UnprocessableEntityHttpException('Verified gateway transaction is required.');
                }
                $tx = Transaction::whereKey($transactionId)
                    ->where('user_id', $user_id)
                    ->where('status', Transaction::PAID)
                    ->lockForUpdate()
                    ->first();
                if (! $tx) {
                    throw new UnprocessableEntityHttpException('Invalid or unpaid transaction.');
                }
                $alreadyUsed = Subscription::where('transaction_id', $tx->id)->exists();
                if ($alreadyUsed) {
                    throw new UnprocessableEntityHttpException('Transaction has already been used for a subscription.');
                }
            }

            $end_date = Carbon::now()->addDays(7);
            if ($plan->trial_days > 0) {
                $end_date = Carbon::now()->addDays($plan->trial_days);
            } else {
                if ($plan->frequency == Plan::WEEKLY) {
                    $end_date = Carbon::now()->addDays(7)->endOfDay();
                } elseif ($plan->frequency == Plan::MONTHLY) {
                    $end_date = Carbon::now()->addMonths(1)->endOfDay();
                } elseif ($plan->frequency == Plan::YEARLY) {
                    $end_date = Carbon::now()->addYears(1)->endOfDay();
                } elseif ($plan->frequency == Plan::UNLIMITED) {
                    $end_date = Carbon::now()->addYears(1)->endOfDay();
                }
            }

            if ($paymentType === Subscription::TYPE_MANUAL && $storeIds) {
                $owner = User::withoutGlobalScope('tenant')->find($user_id);
                $storeData = json_encode([
                    'active_store' => $owner?->tenant_id,
                    'stores' => $storeIds,
                ]);
            }

            $pricing = self::calculatePayableAmount($plan, $user_id);
            $payableAmount = ($offerId !== null && $offerPayableAmount !== null) ? max(0.0, $offerPayableAmount) : $pricing['payable_amount'];

            // SEC-A3: Server-controlled status & payment state machine (never trust client status/is_paid)
            $status = Subscription::PENDING;
            $isPaid = 0;

            if ($isAdminAssigned && isset($data['status'])) {
                $status = (int) $data['status'];
                $isPaid = $status === Subscription::ACTIVE ? 1 : 0;
            } elseif (in_array($paymentType, $gatewayTypes, true) && $isTrustedGateway) {
                $status = Subscription::ACTIVE;
                $isPaid = 1;
            } elseif ($paymentType === Subscription::TYPE_FREE) {
                $payableAmount = 0;
                $status = Subscription::ACTIVE;
                $isPaid = 0;
            } elseif ($paymentType === Subscription::TYPE_MANUAL) {
                // Manual requests ALWAYS start PENDING until Super Admin approval (never self-activated)
                $status = Subscription::PENDING;
                $isPaid = 0;
            }

            $subscriptionData = [
                'user_id' => $user_id,
                'plan_id' => $plan->id,
                'offer_id' => $offerId,
                'transaction_id' => $transactionId,
                'payment_type' => $paymentType,
                'plan_amount' => $pricing['plan_price'],
                'payable_amount' => $payableAmount,
                'plan_frequency' => $plan->frequency,
                'start_date' => Carbon::now(),
                'end_date' => $end_date,
                'trial_ends_at' => $plan->trial_days > 0 ? $end_date : null,
                'status' => $status,
                'is_paid' => $isPaid,
                'notes' => $notes,
                'data' => $storeData ?? null,
            ];

            $subscription = Subscription::create($subscriptionData);

            // Deactivate previous active subscriptions only when new subscription is ACTIVE
            if ($subscription->status == Subscription::ACTIVE) {
                Subscription::where('user_id', $subscription->user_id)
                    ->whereNot('id', $subscription->id)
                    ->where('status', Subscription::ACTIVE)
                    ->update(['status' => Subscription::INACTIVE]);
                if ($storeIds) {
                    $userAllStores = Store::where('user_id', $subscription->user_id)->get();
                    foreach ($userAllStores as $store) {
                        if (! in_array($store->id, $storeIds)) {
                            $store->update(['status' => 0]);
                        }
                    }
                    $disabledStores = Store::where('user_id', $subscription->user_id)->where('status', 0)->get();
                    foreach ($disabledStores as $store) {
                        UserStore::where('store_id', $store->id)->delete();
                        $disabledStoresUsers = User::withoutGlobalScope('tenant')->where('tenant_id', $store->tenant_id)->get();
                        foreach ($disabledStoresUsers as $disabledStoreUser) {
                            $firstActiveStore = UserStore::where('user_id', $disabledStoreUser->id)->first();
                            if ($firstActiveStore && $firstActiveStore->store && $firstActiveStore->store->tenant_id) {
                                $disabledStoreUser->update(['tenant_id' => $firstActiveStore->store->tenant_id]);
                            }
                        }
                    }
                }
            }

            // Add Attachment on private non-public disk: raster images via ImageProcessingService, PDFs untouched
            if ($attachment != null && ! empty($attachment)) {
                $imageService = app(\App\Services\Media\ImageProcessingService::class);
                $mime = strtolower((string) ($attachment->getMimeType() ?: ''));
                if ($imageService->isRasterImageMime($mime)) {
                    $imageService->attachToMediaCollection(
                        $subscription,
                        $attachment,
                        Subscription::ATTACHMENT,
                        'local_protected'
                    );
                } else {
                    $safeExt = strtolower((string) ($attachment->guessExtension() ?: $attachment->extension() ?: 'bin'));
                    $safeFileName = \Illuminate\Support\Str::uuid()->toString() . '.' . preg_replace('/[^a-z0-9]/', '', $safeExt);
                    $subscription->addMedia($attachment)
                        ->usingFileName($safeFileName)
                        ->toMediaCollection(Subscription::ATTACHMENT, 'local_protected');
                }
            }

            DB::commit();

            return $subscription;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
