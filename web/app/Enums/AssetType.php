<?php

namespace App\Enums;

enum AssetType: string
{
    case Email = 'email';
    case Phone = 'phone';
    case Domain = 'domain';
    case Username = 'username';

    public function label(): string
    {
        return match ($this) {
            self::Email => __('Email'),
            self::Phone => __('Téléphone'),
            self::Domain => __('Domaine'),
            self::Username => __("Nom d'utilisateur"),
        };
    }
}
