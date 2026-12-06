<?php

namespace Tests\Unit;

use App\Models\Plan;
use App\Models\PlanLimit;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\SubscriptionReminderLog;
use App\Models\SystemNotification;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

class SubscriptionPhase1DatabaseFoundationTest extends TestCase
{
    /** @test */
    public function plan_model_has_additive_phase_1_fillable_attributes()
    {
        $plan = new Plan();
        $fillable = $plan->getFillable();

        $this->assertContains('tier', $fillable);
        $this->assertContains('is_active', $fillable);
        $this->assertContains('is_public', $fillable);
        $this->assertContains('custom_duration_days', $fillable);
        $this->assertContains('name', $fillable);
        $this->assertContains('price', $fillable);
        $this->assertContains('no_of_stores', $fillable);
    }

    /** @test */
    public function plan_limit_model_has_expected_fillable_and_unlimited_constant()
    {
        $this->assertSame(-1, PlanLimit::UNLIMITED);

        $limit = new PlanLimit([
            'max_stores' => 3,
            'max_products' => PlanLimit::UNLIMITED,
            'max_monthly_sales' => 1000,
            'max_users' => 5,
            'max_warehouses' => 2,
        ]);

        $this->assertSame(3, $limit->max_stores);
        $this->assertSame(-1, $limit->max_products);
        $this->assertSame(1000, $limit->max_monthly_sales);
        $this->assertSame(5, $limit->max_users);
        $this->assertSame(2, $limit->max_warehouses);
    }

    /** @test */
    public function private_plan_offer_availability_logic()
    {
        // 1. Inactive offer is not available
        $offerInactive = new PrivatePlanOffer([
            'is_active' => false,
        ]);
        $this->assertFalse($offerInactive->isAvailable());

        // 2. Active offer without date constraints is available
        $offerActive = new PrivatePlanOffer([
            'is_active' => true,
            'redemptions_count' => 0,
            'max_redemptions' => 10,
        ]);
        $this->assertTrue($offerActive->isAvailable());

        // 3. Expired offer is not available
        $offerExpired = new PrivatePlanOffer([
            'is_active' => true,
            'expires_at' => Carbon::now()->subDay(),
        ]);
        $this->assertFalse($offerExpired->isAvailable());

        // 4. Future start offer is not available yet
        $offerFuture = new PrivatePlanOffer([
            'is_active' => true,
            'starts_at' => Carbon::now()->addDay(),
        ]);
        $this->assertFalse($offerFuture->isAvailable());

        // 5. Exhausted redemptions is not available
        $offerMaxed = new PrivatePlanOffer([
            'is_active' => true,
            'max_redemptions' => 5,
            'redemptions_count' => 5,
        ]);
        $this->assertFalse($offerMaxed->isAvailable());
    }

    /** @test */
    public function private_plan_target_status_constants()
    {
        $this->assertSame('available', PrivatePlanTarget::STATUS_AVAILABLE);
        $this->assertSame('redeemed', PrivatePlanTarget::STATUS_REDEEMED);
        $this->assertSame('revoked', PrivatePlanTarget::STATUS_REVOKED);
        $this->assertSame('expired', PrivatePlanTarget::STATUS_EXPIRED);
    }

    /** @test */
    public function system_notification_types_defined()
    {
        $this->assertSame('subscription_expiring', SystemNotification::TYPE_SUBSCRIPTION_EXPIRING);
        $this->assertSame('subscription_expired', SystemNotification::TYPE_SUBSCRIPTION_EXPIRED);
        $this->assertSame('subscription_grace_period', SystemNotification::TYPE_SUBSCRIPTION_GRACE);
        $this->assertSame('subscription_suspended', SystemNotification::TYPE_SUBSCRIPTION_SUSPENDED);
        $this->assertSame('payment_success', SystemNotification::TYPE_PAYMENT_SUCCESS);
        $this->assertSame('payment_failed', SystemNotification::TYPE_PAYMENT_FAILED);
        $this->assertSame('private_offer_granted', SystemNotification::TYPE_PRIVATE_OFFER);
    }

    /** @test */
    public function subscription_reminder_log_stages_and_channels()
    {
        $this->assertSame('7_days_before', SubscriptionReminderLog::STAGE_7_DAYS_BEFORE);
        $this->assertSame('3_days_before', SubscriptionReminderLog::STAGE_3_DAYS_BEFORE);
        $this->assertSame('1_day_before', SubscriptionReminderLog::STAGE_1_DAY_BEFORE);
        $this->assertSame('on_expiry', SubscriptionReminderLog::STAGE_ON_EXPIRY);
        $this->assertSame('grace_period_ending', SubscriptionReminderLog::STAGE_GRACE_PERIOD_ENDING);
        $this->assertSame('suspended', SubscriptionReminderLog::STAGE_SUSPENDED);

        $this->assertSame('email', SubscriptionReminderLog::CHANNEL_EMAIL);
        $this->assertSame('in_app', SubscriptionReminderLog::CHANNEL_IN_APP);
        $this->assertSame('sms', SubscriptionReminderLog::CHANNEL_SMS);
    }

    /** @test */
    public function subscription_audit_log_actions_defined()
    {
        $this->assertSame('plan_assigned', SubscriptionAuditLog::ACTION_PLAN_ASSIGNED);
        $this->assertSame('plan_changed', SubscriptionAuditLog::ACTION_PLAN_CHANGED);
        $this->assertSame('trial_granted', SubscriptionAuditLog::ACTION_TRIAL_GRANTED);
        $this->assertSame('subscription_extended', SubscriptionAuditLog::ACTION_SUBSCRIPTION_EXTENDED);
        $this->assertSame('suspended', SubscriptionAuditLog::ACTION_SUSPENDED);
        $this->assertSame('reactivated', SubscriptionAuditLog::ACTION_REACTIVATED);
        $this->assertSame('cancelled', SubscriptionAuditLog::ACTION_CANCELLED);
        $this->assertSame('offer_assigned', SubscriptionAuditLog::ACTION_OFFER_ASSIGNED);
    }

    /** @test */
    public function subscription_model_grace_period_and_trial_helpers()
    {
        $now = Carbon::now();

        // 1. In grace period: end_date in past, grace_period_ends_at in future
        $subGrace = new Subscription([
            'start_date' => $now->copy()->subDays(30),
            'end_date' => $now->copy()->subDay(),
            'grace_period_ends_at' => $now->copy()->addDays(4),
        ]);
        $this->assertTrue($subGrace->isInGracePeriod());

        // 2. Not in grace period: end_date still in future
        $subActive = new Subscription([
            'start_date' => $now->copy()->subDays(10),
            'end_date' => $now->copy()->addDays(20),
            'grace_period_ends_at' => $now->copy()->addDays(25),
        ]);
        $this->assertFalse($subActive->isInGracePeriod());

        // 3. Grace period expired: grace_period_ends_at in past
        $subLapsed = new Subscription([
            'start_date' => $now->copy()->subDays(40),
            'end_date' => $now->copy()->subDays(10),
            'grace_period_ends_at' => $now->copy()->subDays(5),
        ]);
        $this->assertFalse($subLapsed->isInGracePeriod());

        // 4. Trial evaluation
        $subTrial = new Subscription([
            'start_date' => $now,
            'trial_ends_at' => $now->copy()->addDays(7),
        ]);
        $this->assertTrue($subTrial->isTrial());

        $subNoTrial = new Subscription([
            'start_date' => $now,
            'trial_ends_at' => null,
        ]);
        $this->assertFalse($subNoTrial->isTrial());
    }

    /** @test */
    public function subscription_fillable_includes_phase_1_fields()
    {
        $sub = new Subscription();
        $fillable = $sub->getFillable();

        $this->assertContains('offer_id', $fillable);
        $this->assertContains('grace_period_ends_at', $fillable);
        $this->assertContains('user_id', $fillable);
        $this->assertContains('plan_id', $fillable);
        $this->assertContains('status', $fillable);
    }
}
