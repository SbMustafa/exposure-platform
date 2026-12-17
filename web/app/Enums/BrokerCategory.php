<?php

namespace App\Enums;

/** What a broker does with personal data — shapes which request types apply. */
enum BrokerCategory: string
{
    case PeopleSearch = 'people_search';
    case MarketingList = 'marketing_list';
    case B2bContacts = 'b2b_contacts';
    case RiskScoring = 'risk_scoring';

    public function label(): string
    {
        return match ($this) {
            self::PeopleSearch => __('Annuaire de personnes'),
            self::MarketingList => __('Liste marketing'),
            self::B2bContacts => __('Contacts professionnels'),
            self::RiskScoring => __('Scoring / risque'),
        };
    }
}
