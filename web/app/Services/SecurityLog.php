<?php

namespace App\Services;

use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\DeviceLabel;

/** Writes the personal security log (logins, MFA, password, assets...). */
final class SecurityLog
{
    public function record(User|int $user, string $type, array $meta = []): SecurityEvent
    {
        $request = request();

        return SecurityEvent::create([
            'user_id' => $user instanceof User ? $user->id : $user,
            'type' => $type,
            'ip' => $request?->ip(),
            'device' => $request ? DeviceLabel::from($request->userAgent()) : null,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
