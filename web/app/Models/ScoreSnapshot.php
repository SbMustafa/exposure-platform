<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScoreSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'organization_id', 'score', 'grade', 'counts', 'subscores', 'created_at'];

    protected function casts(): array
    {
        return [
            'counts' => 'array',
            'subscores' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
