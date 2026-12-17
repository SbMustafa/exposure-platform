<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only: the application never updates or deletes these rows. */
class StaffAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['staff_id', 'action', 'target', 'meta', 'ip', 'created_at'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Staff audit logs cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Staff audit logs cannot be deleted.'));
    }

    public static function record(string $action, ?string $target = null, array $meta = []): void
    {
        static::create([
            'staff_id' => auth()->id(), 'action' => $action, 'target' => $target ? mb_substr($target, 0, 255) : null,
            'meta' => $meta ?: null, 'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
