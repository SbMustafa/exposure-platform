<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class FreeScan extends Model
{
    use HasUlids;

    protected $fillable = ['email_hash', 'ip_hash', 'status', 'claimed_at'];

    protected function casts(): array
    {
        return ['claimed_at' => 'datetime'];
    }
}
