<?php

namespace App\Services\Subscription;

use App\Models\Plan;
use App\Models\PrivatePlanOffer;
use DomainException;

class SubscriptionPricingService
{
    /**
     * Calculate authoritative subscription pricing with strict precedence handling:
     * 1. Fixed custom price (custom_price) takes precedence over percentage discount.
     * 2. Percentage discount (discount_percentage) applies if custom price is not defined.
     * 3. Base plan price applies if no offer is provided.
     *
     * Validates pricing constraints: non-negative price, discount percentage within [0, 100],
     * offer activity, expiration window, and redemption quota.
     *
     * @throws DomainException
     */
    public function calculateOfferPrice(Plan $plan, ?PrivatePlanOffer $offer = null): array
    {
        $precision = (int) config('subscription.pricing_precision', 2);
        $basePrice = (float) $plan->price;

        if ($basePrice < 0) {
            throw new DomainException("Plan base price cannot be negative.");
        }

        $currencyCode = $plan->currency->code ?? 'USD';

        if ($offer === null) {
            $roundedBase = round($basePrice, $precision);

            return [
                'base_price' => $roundedBase,
                'discount_amount' => 0.0,
                'final_price' => $roundedBase,
                'applied_rule' => 'standard_plan_price',
                'offer_id' => null,
                'offer_code' => null,
                'currency_code' => $currencyCode,
            ];
        }

        // Validate plan match
        if ((int) $offer->plan_id !== (int) $plan->id) {
            throw new DomainException("Offer #{$offer->id} ({$offer->offer_code}) belongs to Plan #{$offer->plan_id}, not Plan #{$plan->id}.");
        }

        // Validate offer availability constraints
        if (! $offer->is_active) {
            throw new DomainException("Offer '{$offer->offer_code}' is currently inactive.");
        }

        if ($offer->starts_at && $offer->starts_at->isFuture()) {
            throw new DomainException("Offer '{$offer->offer_code}' redemption window has not started yet.");
        }

        if ($offer->expires_at && $offer->expires_at->isPast()) {
            throw new DomainException("Offer '{$offer->offer_code}' has expired.");
        }

        if ($offer->max_redemptions !== null && $offer->redemptions_count >= $offer->max_redemptions) {
            throw new DomainException("Offer '{$offer->offer_code}' has reached its maximum redemption quota.");
        }

        // Precedence 1: Fixed custom price
        if ($offer->custom_price !== null) {
            $customPrice = (float) $offer->custom_price;

            if ($customPrice < 0) {
                throw new DomainException("Custom offer price cannot be negative.");
            }

            $finalPrice = round($customPrice, $precision);
            $discountAmount = round(max(0.0, $basePrice - $customPrice), $precision);

            return [
                'base_price' => round($basePrice, $precision),
                'discount_amount' => $discountAmount,
                'final_price' => $finalPrice,
                'applied_rule' => 'fixed_custom_price',
                'offer_id' => $offer->id,
                'offer_code' => $offer->offer_code,
                'currency_code' => $currencyCode,
            ];
        }

        // Precedence 2: Percentage discount
        if ($offer->discount_percentage !== null) {
            $discountPercentage = (float) $offer->discount_percentage;

            if ($discountPercentage < 0 || $discountPercentage > 100) {
                throw new DomainException("Discount percentage must be between 0 and 100.");
            }

            $discountAmount = round($basePrice * ($discountPercentage / 100), $precision);
            $finalPrice = round(max(0.0, $basePrice - $discountAmount), $precision);

            return [
                'base_price' => round($basePrice, $precision),
                'discount_amount' => $discountAmount,
                'final_price' => $finalPrice,
                'applied_rule' => 'percentage_discount',
                'discount_percentage' => $discountPercentage,
                'offer_id' => $offer->id,
                'offer_code' => $offer->offer_code,
                'currency_code' => $currencyCode,
            ];
        }

        // Fallback: Base price with offer attached
        $roundedBase = round($basePrice, $precision);

        return [
            'base_price' => $roundedBase,
            'discount_amount' => 0.0,
            'final_price' => $roundedBase,
            'applied_rule' => 'standard_plan_price',
            'offer_id' => $offer->id,
            'offer_code' => $offer->offer_code,
            'currency_code' => $currencyCode,
        ];
    }
}
