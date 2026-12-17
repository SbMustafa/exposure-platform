<?php

return [
    // HMAC key for lookup hashes (emails, IPs). Never reuse APP_KEY.
    'lookup_hash_key' => env('LOOKUP_HASH_KEY'),

    // Version of the terms of service the user accepts at sign-up.
    'terms_version' => '2026-12-01',

    // Free scan: max scans per IP per day.
    'free_scan_per_ip_per_day' => 3,

    // Content Security Policy toggles.
    'hsts' => env('SECURITY_HSTS', false),
];
