<?php

namespace App\Services\Removal;

use App\Models\RemovalRequest;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Pre-fills a CNIL complaint (plainte) for a removal request a broker ignored past the legal deadline
 * or refused without basis. The user reviews and submits it themselves; the request's event timeline
 * and letters are the evidence.
 */
final class CnilComplaint
{
    public function data(RemovalRequest $request): array
    {
        $owner = $request->owner();
        $identity = $owner instanceof User ? $owner->identity() : [];
        if ($owner instanceof User) {
            $name = trim(($identity['first_name'] ?? '').' '.($identity['last_name'] ?? '')) ?: $owner->name;
            $email = $owner->email;
        } else {
            $name = $owner?->name ?? '';
            $email = $owner?->billing_email;
        }

        return [
            'request' => $request,
            'name' => $name,
            'email' => $email,
            'city' => $identity['city'] ?? null,
            'respondent' => $request->target_name,
            'country' => $request->broker?->country,
            'type' => $request->type,
            'legalLabel' => $request->type->legalLabel(),
            'sentAt' => $request->sent_at,
            'deadlineAt' => $request->deadline_at,
            'reference' => strtoupper(substr($request->id, 0, 8)),
            'date' => now(),
        ];
    }

    public function pdf(RemovalRequest $request): string
    {
        return Pdf::setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->loadView('reports.cnil-complaint', $this->data($request))
            ->setPaper('a4')->output();
    }

    public function filename(RemovalRequest $request): string
    {
        return 'plainte-cnil-'.str($request->target_name)->slug().'-'.$request->id.'.pdf';
    }

    /** A complaint only makes sense once the broker ignored the deadline or refused the request. */
    public function isAvailable(RemovalRequest $request): bool
    {
        return $request->next_action === 'cnil_complaint'
            || in_array($request->status->value, ['no_answer', 'refused'], true);
    }
}
