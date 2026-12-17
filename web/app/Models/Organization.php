<?php

namespace App\Models;

use App\Contracts\AssetOwner;
use App\Enums\OrgRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Organization extends Model implements AssetOwner
{
    protected $fillable = ['name', 'siren', 'billing_email', 'monthly_report', 'digest_frequency', 'plan', 'brand_color'];

    protected function casts(): array
    {
        return [
            'monthly_report' => 'boolean',
            'last_digest_at' => 'datetime',
            'last_report_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'current_period_end' => 'datetime',
            'cancel_at_period_end' => 'boolean',
            'alert_webhook_url' => 'encrypted',
            'alert_webhook_failing_since' => 'datetime',
        ];
    }

    /** The accent colour for the client-facing reports, or the platform default. */
    public function brandColor(): string
    {
        return $this->brand_color ?: '#0f172a';
    }

    /**
     * The logo as a base64 data URI, embeddable in a PDF (dompdf renders with remote fetching off),
     * or null. Logos live on the private disk — never served by URL — so this is how both the report
     * and the settings preview read them.
     */
    public function brandLogoDataUri(): ?string
    {
        if (! $this->brand_logo_path || ! Storage::disk('local')->exists($this->brand_logo_path)) {
            return null;
        }
        $mime = str_ends_with($this->brand_logo_path, '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($this->brand_logo_path));
    }

    public function hasWebhook(): bool
    {
        return filled($this->alert_webhook_url) && in_array($this->alert_webhook_type, ['slack', 'teams'], true);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function roleOf(User $user): ?OrgRole
    {
        $role = $this->members()->whereKey($user->id)->value('role');

        return $role ? OrgRole::from($role) : null;
    }

    /** Members who receive security alerts (those who can act on findings). */
    public function alertRecipients()
    {
        return $this->members()->wherePivotIn('role', [OrgRole::Owner->value, OrgRole::Admin->value, OrgRole::Analyst->value])
            ->whereNull('users.deactivated_at')->get();
    }

    public function owner(): ?User
    {
        return $this->members()->wherePivot('role', OrgRole::Owner->value)->first();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** @return HasMany<RemovalRequest, $this> */
    public function removalRequests(): HasMany
    {
        return $this->hasMany(RemovalRequest::class);
    }

    public function activeMandate(): ?RemovalMandate
    {
        return RemovalMandate::activeFor($this);
    }

    public function hasActiveMandate(): bool
    {
        return RemovalMandate::existsFor($this);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    public function scoreSnapshots(): HasMany
    {
        return $this->hasMany(ScoreSnapshot::class);
    }

    public function latestScore(): HasOne
    {
        return $this->hasOne(ScoreSnapshot::class)->latestOfMany('created_at');
    }

    public function ownerKeys(): array
    {
        return ['user_id' => null, 'organization_id' => $this->id];
    }
}
