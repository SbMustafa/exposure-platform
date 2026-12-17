<?php

namespace Database\Seeders;

use App\Models\DataBroker;
use Illuminate\Database\Seeder;

/**
 * Starting catalog of well-known data brokers, as the spec suggests (open opt-out lists give a
 * starting point). Contacts and URLs are indicative and MUST be verified/kept current by platform
 * staff — that is why each row carries last_checked_at = null and a reminder in notes.
 */
class DataBrokerSeeder extends Seeder
{
    public function run(): void
    {
        $brokers = [
            ['name' => 'Solocal (PagesJaunes)', 'country' => 'FR', 'category' => 'people_search', 'searchable' => true, 'search_url_pattern' => 'https://www.pagesjaunes.fr/pagesblanches/recherche?quoiqui={name}&ou={city}', 'removal_method' => 'web_form', 'removal_url' => 'https://www.pagesjaunes.fr/pros/vos-droits', 'median_response_days' => 30, 'relisting_rate' => 10],
            ['name' => 'Lusha', 'country' => 'IL', 'category' => 'b2b_contacts', 'searchable' => false, 'removal_method' => 'web_form', 'removal_url' => 'https://www.lusha.com/opt-out/', 'median_response_days' => 20, 'relisting_rate' => 25],
            ['name' => 'Kaspr', 'country' => 'FR', 'category' => 'b2b_contacts', 'searchable' => false, 'removal_method' => 'email', 'dpo_email' => 'privacy@kaspr.io', 'median_response_days' => 20, 'relisting_rate' => 20],
            ['name' => 'RocketReach', 'country' => 'US', 'category' => 'b2b_contacts', 'searchable' => true, 'removal_method' => 'web_form', 'removal_url' => 'https://rocketreach.co/opt-out', 'median_response_days' => 25, 'relisting_rate' => 30],
            ['name' => 'Spokeo', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'search_url_pattern' => 'https://www.spokeo.com/search?q={name}', 'removal_method' => 'web_form', 'removal_url' => 'https://www.spokeo.com/optout', 'median_response_days' => 7, 'relisting_rate' => 35],
            ['name' => 'Whitepages', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'search_url_pattern' => 'https://www.whitepages.com/name/{name}', 'removal_method' => 'web_form', 'removal_url' => 'https://www.whitepages.com/suppression-requests', 'median_response_days' => 10, 'relisting_rate' => 40],
            ['name' => 'Acxiom (LiveRamp)', 'country' => 'US', 'category' => 'marketing_list', 'searchable' => false, 'removal_method' => 'web_form', 'removal_url' => 'https://liveramp.com/opt_out/', 'median_response_days' => 30, 'relisting_rate' => 15],
            ['name' => 'Oracle Data Cloud', 'country' => 'US', 'category' => 'marketing_list', 'searchable' => false, 'removal_method' => 'email', 'dpo_email' => 'dpo_global@oracle.com', 'median_response_days' => 45, 'relisting_rate' => 10],
        ];

        foreach ($brokers as $b) {
            DataBroker::updateOrCreate(
                ['name' => $b['name'], 'country' => $b['country']],
                $b + [
                    'info_required' => ['name', 'email'],
                    'is_active' => true,
                    'last_checked_at' => null,
                    'notes' => 'Contact et URL à vérifier par le staff avant le premier envoi.',
                ],
            );
        }
    }
}
