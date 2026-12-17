<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnownDevice extends Model
{
    protected $fillable = ['user_id', 'device_hash', 'label', 'last_seen_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
