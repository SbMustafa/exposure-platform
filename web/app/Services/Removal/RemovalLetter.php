<?php

namespace App\Services\Removal;

use App\Models\RemovalRequest;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Builds the formal GDPR letter a removal request sends to a broker (Article 15/17/21), filled from
 * the user's identity profile and the concerned asset, cited in the user's language. The letter
 * necessarily contains the user's OWN identifiers (name, email, phone) — that is what lets the broker
 * find and erase the record; it is the user exercising their own rights under a signed mandate.
 */
final class RemovalLetter
{
    public function data(RemovalRequest $request): array
    {
        $owner = $request->owner();
        $identity = $owner instanceof User ? $owner->identity() : [];
        if ($owner instanceof User) {
            $name = trim(($identity['first_name'] ?? '').' '.($identity['last_name'] ?? '')) ?: $owner->name;
            $defaultIdentifier = $owner->email;
        } else {
            $name = $owner?->name ?? $request->target_name; // organization name
            $defaultIdentifier = $owner?->billing_email;
        }

        return [
            'request' => $request,
            'type' => $request->type,
            'legalLabel' => $request->type->legalLabel(),
            'brokerName' => $request->broker?->name ?? $request->target_name,
            'dpoEmail' => $request->broker?->dpo_email,
            'targetUrl' => $request->target_url,
            'name' => $name,
            'birthYear' => $identity['birth_year'] ?? null,
            'city' => $identity['city'] ?? null,
            // The real identifier (not the masked display_value): the broker must be able to find and
            // erase exactly this. It is the owner's own data, requested under their signed mandate.
            'concerned' => $request->asset?->value ?? $defaultIdentifier,
            'reference' => strtoupper(substr($request->id, 0, 8)),
            'date' => now(),
        ];
    }

    public function pdf(RemovalRequest $request): string
    {
        return Pdf::setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->loadView('reports.removal-letter', $this->data($request))
            ->setPaper('a4')->output();
    }

    public function filename(RemovalRequest $request): string
    {
        return str($request->target_name)->slug().'-'.$request->type->value.'-'.$request->id.'.pdf';
    }
}
