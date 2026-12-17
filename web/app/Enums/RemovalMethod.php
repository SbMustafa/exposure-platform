<?php

namespace App\Enums;

/** How a request reaches a broker. */
enum RemovalMethod: string
{
    case Email = 'email';
    case WebForm = 'web_form';
    case Postal = 'postal';

    public function label(): string
    {
        return match ($this) {
            self::Email => __('E-mail au DPO'),
            self::WebForm => __('Formulaire en ligne'),
            self::Postal => __('Courrier postal'),
        };
    }
}
