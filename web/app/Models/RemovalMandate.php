<?php

namespace App\Models;

use App\Contracts\AssetOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The electronic mandate signed before the platform may send requests on an owner's behalf.
 * Personal mandate: user_id set, organization_id NULL. Organization mandate: organization_id set,
 * user_id = the member who signed (for audit). Kept as a history, so the active one is the latest
 * unrevoked row for that owner.
 */
class RemovalMandate extends Model
{
    protected $fillable = ['user_id', 'organization_id', 'version', 'scope', 'signed_at', 'signature_ip', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public static function activeFor(AssetOwner $owner): ?self
    {
        return self::scopeForOwner($owner)->whereNull('revoked_at')->latest('signed_at')->first();
    }

    public static function existsFor(AssetOwner $owner): bool
    {
        return self::scopeForOwner($owner)->whereNull('revoked_at')->exists();
    }

    /** @return Builder<self> */
    private static function scopeForOwner(AssetOwner $owner): Builder
    {
        return $owner instanceof Organization
            ? self::query()->where('organization_id', $owner->id)
            : self::query()->where('user_id', $owner->id)->whereNull('organization_id');
    }
}
