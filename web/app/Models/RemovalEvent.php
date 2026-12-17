<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemovalEvent extends Model
{
    public const UPDATED_AT = null; // events are append-only; only created_at

    protected $fillable = ['removal_request_id', 'type', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<RemovalRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(RemovalRequest::class, 'removal_request_id');
    }
}
