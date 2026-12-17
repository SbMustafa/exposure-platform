<?php

namespace App\Models;

use App\Contracts\AssetOwner;
use App\Enums\RemovalMethod;
use App\Enums\RemovalStatus;
use App\Enums\RemovalType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemovalRequest extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id', 'organization_id', 'finding_id', 'asset_id', 'data_broker_id', 'target_name', 'target_url',
        'type', 'method', 'legal_basis', 'status', 'status_reason', 'reply_classification',
        'sent_at', 'acknowledged_at', 'completed_at', 'refused_at', 'deadline_at',
        'next_action', 'next_action_at', 'letter_path', 'confirmed_by_rescan',
    ];

    protected function casts(): array
    {
        return [
            'type' => RemovalType::class,
            'method' => RemovalMethod::class,
            'status' => RemovalStatus::class,
            'confirmed_by_rescan' => 'boolean',
            'sent_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'completed_at' => 'datetime',
            'refused_at' => 'datetime',
            'deadline_at' => 'datetime',
            'next_action_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DataBroker, $this> */
    public function broker(): BelongsTo
    {
        return $this->belongsTo(DataBroker::class, 'data_broker_id');
    }

    /** @return BelongsTo<Finding, $this> */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return HasMany<RemovalEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(RemovalEvent::class)->orderBy('created_at');
    }

    public function owner(): AssetOwner
    {
        return $this->organization_id
            ? Organization::find($this->organization_id)
            : User::find($this->user_id);
    }

    /** Append an entry to the request's evidence timeline. */
    public function record(string $type, ?string $note = null): RemovalEvent
    {
        return $this->events()->create(['type' => $type, 'note' => $note, 'created_at' => now()]);
    }

    /** @param  Builder<RemovalRequest>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', RemovalStatus::openValues());
    }

    /** @param  Builder<RemovalRequest>  $query */
    public function scopeDueForAction(Builder $query): void
    {
        $query->whereNotNull('next_action_at')->where('next_action_at', '<=', now())
            ->whereIn('status', RemovalStatus::openValues());
    }
}
