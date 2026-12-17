<?php

namespace App\Services;

use App\Contracts\AssetOwner;
use App\Models\Organization;

/**
 * Which plan applies to a person or an organization, and its limits.
 * Without Stripe configured (development), people get the default plan and organizations Business.
 */
final class Plans
{
    private const ACTIVE = ['active', 'trialing', 'past_due'];

    public function of(AssetOwner $owner): string
    {
        if ($owner->plan && in_array($owner->subscription_status, self::ACTIVE, true)) {
            return $owner->plan;
        }
        if ($owner->plan && $owner->trial_ends_at?->isFuture()) {
            return $owner->plan;
        }
        if (! $this->billingEnabled()) {
            return $owner instanceof Organization ? 'business' : config('plans.default');
        }

        // No paid plan: people fall back to Free; organizations are paused (data kept, no new scans).
        return $owner instanceof Organization ? 'inactive' : 'free';
    }

    public function limit(AssetOwner $owner, string $key): int
    {
        return (int) config('plans.'.$this->of($owner).'.'.$key, 0);
    }

    public function billingEnabled(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function isPaused(AssetOwner $owner): bool
    {
        return $this->of($owner) === 'inactive';
    }
}
