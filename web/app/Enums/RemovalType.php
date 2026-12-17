<?php

namespace App\Enums;

/** The kind of GDPR request sent to a broker, and the law it cites. */
enum RemovalType: string
{
    case Access = 'access';                        // Article 15
    case Erasure = 'erasure';                      // Article 17
    case Objection = 'objection';                  // Article 21
    case ConsentWithdrawal = 'consent_withdrawal'; // Article 7(3)
    case Delisting = 'delisting';                  // right to be forgotten (Article 17)

    public function label(): string
    {
        return match ($this) {
            self::Access => __('Demande d’accès'),
            self::Erasure => __('Demande d’effacement'),
            self::Objection => __('Opposition au marketing'),
            self::ConsentWithdrawal => __('Retrait du consentement'),
            self::Delisting => __('Déréférencement'),
        };
    }

    /** Machine value stored on the request. */
    public function legalBasis(): string
    {
        return match ($this) {
            self::Access => 'gdpr_art_15',
            self::Erasure => 'gdpr_art_17',
            self::Objection => 'gdpr_art_21',
            self::ConsentWithdrawal => 'gdpr_art_7_3',
            self::Delisting => 'gdpr_art_17_rtbf',
        };
    }

    /** Human label of the legal basis, for letters and the UI. */
    public function legalLabel(): string
    {
        return match ($this) {
            self::Access => __('article 15 du RGPD'),
            self::Erasure => __('article 17 du RGPD'),
            self::Objection => __('article 21 du RGPD'),
            self::ConsentWithdrawal => __('article 7, paragraphe 3, du RGPD'),
            self::Delisting => __('article 17 du RGPD (droit à l’oubli)'),
        };
    }
}
