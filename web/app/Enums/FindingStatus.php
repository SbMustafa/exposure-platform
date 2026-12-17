<?php

namespace App\Enums;

enum FindingStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case FixedPending = 'fixed_pending';
    case Fixed = 'fixed';
    case AcceptedRisk = 'accepted_risk';
    case FalsePositive = 'false_positive';

    public function label(): string
    {
        return match ($this) {
            self::New => __('Nouveau'),
            self::InProgress => __('En cours'),
            self::FixedPending => __('Corrigé, en attente de vérification'),
            self::Fixed => __('Corrigé'),
            self::AcceptedRisk => __('Risque accepté'),
            self::FalsePositive => __('Faux positif'),
        };
    }

    /** Statuses that still count against the score. */
    public function isOpen(): bool
    {
        return in_array($this, [self::New, self::InProgress, self::FixedPending], true);
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::New->value, self::InProgress->value, self::FixedPending->value];
    }
}
