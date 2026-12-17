<?php

namespace App\Models;

use App\Contracts\AssetOwner;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

#[Fillable(['name', 'email', 'password', 'locale', 'timezone', 'terms_version', 'terms_accepted_at', 'marketing_opt_in', 'digest_frequency', 'quiet_start', 'quiet_end', 'quiet_bypass_critical', 'identity_profile', 'theme'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements AssetOwner, HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'quiet_bypass_critical' => 'boolean',
            'deactivated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'current_period_end' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'identity_profile' => 'encrypted:array',
            'last_digest_at' => 'datetime',
            'last_monthly_summary_at' => 'datetime',
            'last_broker_scan_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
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

    /** @return HasMany<ScoreSnapshot, $this> */
    public function scoreSnapshots(): HasMany
    {
        return $this->hasMany(ScoreSnapshot::class);
    }

    /** @return HasOne<ScoreSnapshot, $this> */
    public function latestScore(): HasOne
    {
        return $this->hasOne(ScoreSnapshot::class)->latestOfMany('created_at');
    }

    /** @return HasMany<SecurityEvent, $this> */
    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class);
    }

    /** @return HasMany<KnownDevice, $this> */
    public function knownDevices(): HasMany
    {
        return $this->hasMany(KnownDevice::class);
    }

    public function ownerKeys(): array
    {
        return ['user_id' => $this->id, 'organization_id' => null];
    }

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot('role')->withTimestamps();
    }

    /** @return HasMany<RemovalRequest, $this> */
    public function removalRequests(): HasMany
    {
        return $this->hasMany(RemovalRequest::class);
    }

    /** @return HasMany<RemovalMandate, $this> */
    public function mandates(): HasMany
    {
        return $this->hasMany(RemovalMandate::class);
    }

    /** @return HasMany<BrokerListing, $this> */
    public function brokerListings(): HasMany
    {
        return $this->hasMany(BrokerListing::class);
    }

    public function activeMandate(): ?RemovalMandate
    {
        return RemovalMandate::activeFor($this); // personal mandate only (organization_id NULL)
    }

    public function hasActiveMandate(): bool
    {
        return RemovalMandate::existsFor($this);
    }

    public function preferredLocale(): string
    {
        return $this->locale ?: 'fr';
    }

    /** @return array{first_name?: string, last_name?: string, birth_year?: int, city?: string} */
    public function identity(): array
    {
        return $this->identity_profile ?? [];
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null && $this->suspended_at === null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->staff_role === 'super_admin';
    }

    public function supportGrants(): HasMany
    {
        return $this->hasMany(SupportAccessGrant::class);
    }

    /** True when "now" falls inside the user's quiet hours, in their own time zone. */
    public function inQuietHours(?CarbonInterface $at = null): bool
    {
        if (! $this->quiet_start || ! $this->quiet_end) {
            return false;
        }

        $time = ($at ?? now())->copy()->setTimezone($this->timezone ?: 'Europe/Paris')->format('H:i:s');
        $start = substr($this->quiet_start, 0, 8);
        $end = substr($this->quiet_end, 0, 8);

        // Quiet hours can cross midnight (22:00 -> 07:00).
        return $start <= $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
