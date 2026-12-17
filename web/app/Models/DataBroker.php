<?php

namespace App\Models;

use App\Enums\BrokerCategory;
use App\Enums\RemovalMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataBroker extends Model
{
    protected $fillable = [
        'name', 'country', 'category', 'searchable', 'search_url_pattern', 'removal_method',
        'dpo_email', 'removal_url', 'postal_address', 'info_required', 'median_response_days',
        'relisting_rate', 'notes', 'is_active', 'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => BrokerCategory::class,
            'removal_method' => RemovalMethod::class,
            'searchable' => 'boolean',
            'is_active' => 'boolean',
            'info_required' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @return HasMany<RemovalRequest, $this> */
    public function removalRequests(): HasMany
    {
        return $this->hasMany(RemovalRequest::class);
    }
}
