<?php

namespace App\Services\Removal;

use App\Enums\RemovalStatus;
use App\Models\RemovalRequest;

/**
 * Moves a removal request through its GDPR lifecycle and keeps the deadline / next-action dates in
 * step. Under GDPR a company has one month to answer, extendable by two more if it says why; no
 * answer after 30 days triggers a reminder, and no answer past the legal deadline triggers a CNIL
 * complaint. Every transition is recorded on the request's evidence timeline.
 */
final class RemovalLifecycle
{
    /** The request has gone out: start the legal clock and schedule the 30-day reminder. */
    public function markSent(RemovalRequest $request): RemovalRequest
    {
        $request->forceFill([
            'status' => RemovalStatus::Sent,
            'sent_at' => $request->sent_at ?? now(),
            'deadline_at' => ($request->sent_at ?? now())->copy()->addMonth(),
            'next_action' => 'reminder',
            'next_action_at' => ($request->sent_at ?? now())->copy()->addDays(30),
        ])->save();
        $request->record('sent');

        return $request;
    }

    /** The broker acknowledged. An extension (art. 12(3)) pushes the deadline to three months total. */
    public function markAcknowledged(RemovalRequest $request, bool $extended = false): RemovalRequest
    {
        $base = $request->sent_at ?? now();
        $deadline = $extended ? $base->copy()->addMonths(3) : ($request->deadline_at ?? $base->copy()->addMonth());
        $request->forceFill([
            'status' => RemovalStatus::Acknowledged,
            'acknowledged_at' => now(),
            'deadline_at' => $deadline,
            'next_action' => 'await_deadline',
            'next_action_at' => $deadline,
        ])->save();
        $request->record('acknowledged', $extended ? 'extended_to_3_months' : null);

        return $request;
    }

    /** The data is gone. Note whether a re-scan confirmed it — a broker's word alone is not the end. */
    public function markCompleted(RemovalRequest $request, bool $confirmedByRescan = false): RemovalRequest
    {
        $request->forceFill([
            'status' => RemovalStatus::Completed,
            'completed_at' => now(),
            'confirmed_by_rescan' => $confirmedByRescan,
            'reply_classification' => 'deleted',
            'next_action' => null,
            'next_action_at' => null,
        ])->save();
        $request->record('completed', $confirmedByRescan ? 'confirmed_by_rescan' : 'claimed_by_broker');

        return $request;
    }

    public function markRefused(RemovalRequest $request, ?string $reason = null): RemovalRequest
    {
        $request->forceFill([
            'status' => RemovalStatus::Refused,
            'refused_at' => now(),
            'status_reason' => $reason,
            'reply_classification' => 'refused',
            'next_action' => 'complaint',
            'next_action_at' => now(),
        ])->save();
        $request->record('refused', $reason);

        return $request;
    }

    /** A 30-day reminder went out; look again in 15 days, or escalate to CNIL past the deadline. */
    public function remind(RemovalRequest $request): RemovalRequest
    {
        if ($request->deadline_at && $request->deadline_at->isPast()) {
            // Escalation is now a user action (file a CNIL complaint), not a scheduled one:
            // clearing next_action_at drops it out of the follow-up queue so it won't re-fire.
            $request->forceFill([
                'status' => RemovalStatus::NoAnswer,
                'next_action' => 'cnil_complaint',
                'next_action_at' => null,
            ])->save();
            $request->record('deadline_missed');

            return $request;
        }

        $request->forceFill(['next_action' => 'reminder', 'next_action_at' => now()->addDays(15)])->save();
        $request->record('reminder');

        return $request;
    }
}
