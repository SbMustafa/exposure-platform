<?php

namespace App\Models;

use App\Contracts\AssetOwner;
use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Services\Domain\DomainVerifier;
use App\Support\LookupHash;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use HasUlids;

    protected $fillable = [
        'type', 'value', 'value_hash', 'display_value', 'status', 'verification_sent_at', 'verified_at', 'reverify_at',
        'last_scanned_at', 'verification_method', 'verification_token', 'last_verification_check_at', 'last_light_scan_at',
        'user_id', 'organization_id', 'is_employee', 'label', 'offboarded_at',
    ];

    protected $hidden = ['value', 'value_hash', 'verification_token'];

    protected function casts(): array
    {
        return [
            'type' => AssetType::class,
            'status' => AssetStatus::class,
            'value' => 'encrypted',
            'verification_sent_at' => 'datetime',
            'verified_at' => 'datetime',
            'reverify_at' => 'datetime',
            'last_scanned_at' => 'datetime',
            'verification_token' => 'encrypted',
            'last_verification_check_at' => 'datetime',
            'last_light_scan_at' => 'datetime',
            'is_employee' => 'boolean',
            'offboarded_at' => 'datetime',
        ];
    }

    /** Attributes for a new domain asset. The verification token is what the owner publishes (DNS or file). */
    public static function domainAttributes(string $domain): array
    {
        return [
            'type' => AssetType::Domain,
            'value' => $domain,
            'value_hash' => LookupHash::make('domain', $domain),
            'display_value' => $domain,
            'verification_token' => DomainVerifier::newToken(),
        ];
    }

    /** A phone number asset (normalised to international form). */
    public static function phoneAttributes(string $phone): array
    {
        return [
            'type' => AssetType::Phone,
            'value' => $phone,
            'value_hash' => LookupHash::make('phone', $phone),
            'display_value' => PhoneNumber::mask($phone),
        ];
    }

    /** A username, proven by a code in a public profile bio. Lookups are case-insensitive. */
    public static function usernameAttributes(string $username): array
    {
        return [
            'type' => AssetType::Username,
            'value' => $username,
            'value_hash' => LookupHash::make('username', mb_strtolower($username)),
            'display_value' => $username,
            'verification_token' => DomainVerifier::newToken(),
        ];
    }

    /** @return HasMany<DomainSnapshot, $this> */
    public function snapshots(): HasMany
    {
        return $this->hasMany(DomainSnapshot::class);
    }

    /** Builds the attributes for a new email asset (encrypted value, lookup hash, masked display). */
    public static function emailAttributes(string $email): array
    {
        $email = LookupHash::normalizeEmail($email);

        return [
            'type' => AssetType::Email,
            'value' => $email,
            'value_hash' => LookupHash::email($email),
            'display_value' => self::maskEmail($email),
        ];
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, min(2, max(1, mb_strlen($local) - 1)));

        return $visible.str_repeat('•', max(1, mb_strlen($local) - mb_strlen($visible))).'@'.$domain;
    }

    public function isVerified(): bool
    {
        return $this->status === AssetStatus::Verified;
    }

    /** @param Builder<Asset> $query */
    public function scopeVerified(Builder $query): void
    {
        $query->where('status', AssetStatus::Verified);
    }

    /** The person or the organization this asset belongs to. */
    public function owner(): AssetOwner
    {
        return $this->organization_id ? $this->organization : $this->user;
    }

    /** False when the owner account is being deleted. */
    public function ownerIsActive(): bool
    {
        return $this->organization_id ? $this->organization !== null : (bool) $this->user?->isActive();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @param Builder<Asset> $query */
    public function scopeMonitored(Builder $query): void
    {
        $query->whereNull('offboarded_at');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Finding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** @return HasMany<Scan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }
}
