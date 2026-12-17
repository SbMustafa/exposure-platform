<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('En attente de vérification'),
            self::Verified => __('Vérifié'),
            self::Expired => __('Vérification expirée'),
            self::Failed => __('Vérification échouée'),
        };
    }
}
