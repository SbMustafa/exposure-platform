<?php

// Plan limits (spec: "Plans and user types"). Prices live in Stripe; ids come from the environment.
return [
    // Plan for people when billing is not configured (development).
    'default' => env('DEFAULT_PLAN', 'personal'),

    // Trial length when an organization is created (no card needed).
    'business_trial_days' => 14,

    'free' => ['emails' => 1, 'usernames' => 0, 'domains' => 0, 'employees' => 0, 'rescan' => 'monthly'],
    'personal' => ['emails' => 5, 'usernames' => 3, 'domains' => 0, 'employees' => 0, 'rescan' => 'daily', 'stripe_price' => env('STRIPE_PRICE_PERSONAL')],
    'business' => ['emails' => 0, 'usernames' => 0, 'domains' => 3, 'employees' => 50, 'rescan' => 'daily', 'stripe_price' => env('STRIPE_PRICE_BUSINESS')],
    // Organization without an active subscription: everything is kept, nothing new is scanned.
    'inactive' => ['emails' => 0, 'usernames' => 0, 'domains' => 0, 'employees' => 0, 'rescan' => 'never'],
];
