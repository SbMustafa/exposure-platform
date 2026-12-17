<?php

return [
    // Bump when the mandate wording changes; a user on an old version is asked to re-sign.
    'mandate_version' => '2026-12',

    /*
     * How requests leave the platform:
     *  - 'assisted' (default): the platform generates the letter/email as a PDF the user sends
     *    themselves. No external send, no per-user alias domain needed — safe without extra infra.
     *  - 'email': the platform emails the broker's DPO directly from a per-user alias (needs a real
     *    sending domain). Only enable once that infrastructure exists.
     */
    'sending_mode' => env('REMOVAL_SENDING_MODE', 'assisted'),

    // Per-user reply alias domain, e.g. "removals.example.com" → u4821@removals.example.com. Null in assisted mode.
    'from_domain' => env('REMOVAL_FROM_DOMAIN'),

    // Google removal forms the user is pointed to (kept here so staff can update them).
    'google_forms' => [
        // Results about you / personal contact details.
        'personal_info' => 'https://support.google.com/websearch/troubleshooter/9685456',
        // EU right-to-be-forgotten delisting.
        'rtbf' => 'https://reportcontent.google.com/forms/rtbf',
    ],
];
