<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Organization;

/** Organization audit trail: every action, with who, when and from which IP. */
final class Audit
{
    public function record(Organization $org, string $action, ?string $target = null, array $meta = []): void
    {
        AuditLog::create([
            'organization_id' => $org->id,
            'user_id' => auth()->id(),
            'action' => $action,
            'target' => $target ? mb_substr($target, 0, 255) : null,
            'meta' => $meta ?: null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
