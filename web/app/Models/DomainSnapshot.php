<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['asset_id', 'scan_id', 'data', 'created_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }
}
