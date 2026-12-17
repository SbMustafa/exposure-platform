<?php

return [
    // Breach data source: 'leakcheck' (free public API, real), 'hibp' (paid key) or 'fake' (demo).
    'breach' => [
        'driver' => env('BREACH_PROVIDER', env('HIBP_FAKE', true) ? 'fake' : 'hibp'),
    ],

    'hibp' => [
        'api_key' => env('HIBP_API_KEY'),
        // Without a key the platform uses simulated data, clearly labelled as such in the UI.
        'fake' => env('HIBP_FAKE', true) || ! env('HIBP_API_KEY'),
        'base_url' => 'https://haveibeenpwned.com/api/v3',
        // Requests per minute allowed by the subscription (Pwned 1 = 10 rpm).
        'rpm' => (int) env('HIBP_RPM', 10),
        'user_agent' => env('APP_NAME', 'Exposure').'-exposure-monitor',
    ],
    // Infostealer logs. "fake" (default for development) or "hudsonrock" (free public lookups).
    'stealer' => [
        'driver' => env('STEALER_PROVIDER', 'fake'),
        'base_url' => 'https://cavalier.hudsonrock.com/api/json/v2/osint-tools',
        'api_key' => env('HUDSONROCK_API_KEY'),
    ],
    // Clear-text leaked passwords, shown only to the owner of the account's verified email.
    // "fake" (development) or "leakcheck". Fetched on demand, never stored.
    'leaked_passwords' => [
        'driver' => env('LEAKED_PASSWORD_PROVIDER', 'fake'),
        'leakcheck_key' => env('LEAKCHECK_API_KEY'),
    ],
    'pwned_passwords' => [
        'base_url' => 'https://api.pwnedpasswords.com',
    ],
];
