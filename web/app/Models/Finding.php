<?php

namespace App\Models;

use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Services\Findings\FindingText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Finding extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id', 'asset_id', 'module', 'type', 'fingerprint', 'title', 'summary', 'severity', 'evidence',
        'data_types', 'source', 'is_simulated', 'occurred_on', 'first_seen_at', 'last_seen_at', 'status',
        'status_reason', 'accepted_until', 'completed_steps', 'came_back', 'resolved_at', 'alerted_at', 'organization_id', 'assignee_id', 'due_on', 'due_reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'severity' => Severity::class,
            'status' => FindingStatus::class,
            'evidence' => 'encrypted:array',
            'data_types' => 'array',
            'completed_steps' => 'array',
            'is_simulated' => 'boolean',
            'came_back' => 'boolean',
            'occurred_on' => 'date',
            'accepted_until' => 'date',
            'due_on' => 'date',
            'due_reminded_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** Title in the current language (rebuilt from the finding's facts). */
    public function localizedTitle(): string
    {
        $e = $this->evidence ?? [];

        return match ($this->type) {
            'breach_password', 'breach_no_password' => match (true) {
                ! isset($e['breach']) => $this->title,
                // Company view: name the (masked) employee address rather than "your email".
                (bool) $this->asset?->is_employee => __('L’adresse :email apparaît dans la fuite :breach', ['email' => $this->asset->display_value, 'breach' => $e['title'] ?? $e['breach']]),
                default => FindingText::breachTitle($e['title'] ?? $e['breach'], $e['kind'] ?? 'email'),
            },
            'paste' => isset($e['source']) ? FindingText::pasteTitle($e['source']) : $this->title,
            default => isset($e['_title']['k']) ? __($e['_title']['k'], $e['_title']['p'] ?? []) : $this->title,
        };
    }

    public function localizedSummary(): string
    {
        $e = $this->evidence ?? [];

        return match ($this->type) {
            'breach_password', 'breach_no_password' => isset($e['breach'])
                ? FindingText::breachSummary($e['title'] ?? $e['breach'], $this->occurred_on, (int) ($e['accounts'] ?? 0), $this->data_types ?? [], (bool) ($e['verified'] ?? true), $e['kind'] ?? 'email')
                : $this->summary,
            'paste' => isset($e['source']) ? FindingText::pasteSummary($e['source'], $this->occurred_on) : $this->summary,
            default => isset($e['_summary']['k']) ? __($e['_summary']['k'], $e['_summary']['p'] ?? []) : $this->summary,
        };
    }

    /** @param Builder<Finding> $query */
    public function scopeOpen(Builder $query): void
    {
        // Findings of offboarded employees no longer count: their monitoring has stopped.
        $query->whereIn('status', FindingStatus::openValues())
            ->whereHas('asset', fn (Builder $a) => $a->whereNull('offboarded_at'));
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(FindingComment::class)->oldest('created_at');
    }

    /** @return HasMany<RemovalRequest, $this> */
    public function removalRequests(): HasMany
    {
        return $this->hasMany(RemovalRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
