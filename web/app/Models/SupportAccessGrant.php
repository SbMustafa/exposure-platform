<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportAccessGrant extends Model
{
    protected $fillable = ['user_id', 'staff_id', 'reason', 'approved_at', 'denied_at', 'expires_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'denied_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function isActive(): bool
    {
        return $this->approved_at !== null && $this->expires_at?->isFuture();
    }

    public function isPending(): bool
    {
        return $this->approved_at === null && $this->denied_at === null && $this->created_at->gt(now()->subDays(7));
    }
}
