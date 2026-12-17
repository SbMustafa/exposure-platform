<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrokerListing extends Model
{
    use HasUlids;

    protected $fillable = ['user_id', 'data_broker_id', 'confidence', 'matched', 'result_url', 'status', 'checked_at'];

    protected function casts(): array
    {
        return ['matched' => 'boolean', 'checked_at' => 'datetime'];
    }

    /** @return BelongsTo<DataBroker, $this> */
    public function broker(): BelongsTo
    {
        return $this->belongsTo(DataBroker::class, 'data_broker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<BrokerListing>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', '!=', 'dismissed');
    }
}
