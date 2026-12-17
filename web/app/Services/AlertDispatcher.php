<?php

namespace App\Services;

use App\Contracts\AssetOwner;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\FindingsDigest;
use App\Notifications\NewFindingsAlert;
use Illuminate\Support\Collection;

/**
 * Who gets told what, and when:
 * - critical/high: immediately, unless quiet hours (critical can bypass them if the person allows it);
 * - medium/low: in the daily or weekly digest.
 * For an organization, the recipients are the members who can act on findings (owner, admins, analysts).
 * A finding is alerted once (findings.alerted_at); one email per batch, never one per finding
 * (10 employees in the same breach make one alert, not ten).
 */
final class AlertDispatcher
{
    private const URGENT = [Severity::Critical, Severity::High];

    public function __construct(private readonly WebhookNotifier $webhook) {}

    public function flushUrgent(AssetOwner $owner): int
    {
        $recipients = $this->recipients($owner);
        $pending = $this->pending($owner)->filter(fn (Finding $f) => in_array($f->severity, self::URGENT, true));
        if ($pending->isEmpty() || $recipients->isEmpty()) {
            return 0;
        }

        $hasCritical = $pending->contains(fn (Finding $f) => $f->severity === Severity::Critical);
        $awake = $recipients->filter(fn (User $u) => ! $u->inQuietHours() || ($u->quiet_bypass_critical && $hasCritical));

        // A person in quiet hours: keep the alert for later. An organization: alert whoever is available.
        if ($awake->isEmpty() || ($owner instanceof User && $awake->count() < $recipients->count())) {
            return 0;
        }

        $first = $pending->sortByDesc(fn (Finding $f) => $f->severity->rank())->first();
        foreach ($awake as $user) {
            $user->notify(new NewFindingsAlert($pending->count(), $first));
        }
        if ($owner instanceof Organization) {
            $this->webhook->urgent($owner, $pending->count(), $first);
        }
        $this->markAlerted($pending);

        return $pending->count();
    }

    public function sendDigestIfDue(AssetOwner $owner): bool
    {
        $frequency = $owner->digest_frequency ?: 'daily';
        $interval = $frequency === 'weekly' ? now()->subDays(7)->addHour() : now()->subDay()->addHour();
        if ($owner->last_digest_at && $owner->last_digest_at->gt($interval)) {
            return false;
        }

        $recipients = $this->recipients($owner)->reject(fn (User $u) => $u->inQuietHours()
            // Digests go out from 8 am, local time.
            || (int) now()->setTimezone($u->timezone ?: 'Europe/Paris')->format('G') < 8);
        if ($recipients->isEmpty()) {
            return false;
        }

        $pending = $this->pending($owner)->reject(fn (Finding $f) => in_array($f->severity, self::URGENT, true));
        $owner->forceFill(['last_digest_at' => now()])->saveQuietly();
        if ($pending->isEmpty()) {
            return false;
        }

        $counts = $pending->groupBy(fn (Finding $f) => $f->severity->value)->map->count()->all();
        foreach ($recipients as $user) {
            $user->notify(new FindingsDigest($counts, $frequency, $owner instanceof Organization ? $owner->name : null));
        }
        if ($owner instanceof Organization) {
            $this->webhook->digest($owner, $counts, $frequency);
        }
        $this->markAlerted($pending);

        return true;
    }

    /** @return Collection<int, User> */
    private function recipients(AssetOwner $owner): Collection
    {
        if ($owner instanceof Organization) {
            return $owner->alertRecipients();
        }

        return $owner->isActive() ? collect([$owner]) : collect();
    }

    /** @return Collection<int, Finding> */
    private function pending(AssetOwner $owner): Collection
    {
        return $owner->findings()->open()->whereNull('alerted_at')->get();
    }

    /** @param Collection<int, Finding> $findings */
    private function markAlerted(Collection $findings): void
    {
        Finding::whereIn('id', $findings->pluck('id'))->update(['alerted_at' => now()]);
    }
}
