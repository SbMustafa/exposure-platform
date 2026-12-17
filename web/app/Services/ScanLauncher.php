<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Enums\ScanStatus;
use App\Jobs\ScanAsset;
use App\Models\Asset;
use App\Models\Scan;
use App\Notifications\DomainVerificationLost;
use App\Services\Domain\DomainVerifier;
use App\Services\Domain\ScannerQueue;
use Illuminate\Support\Facades\Notification;

final class ScanLauncher
{
    public function __construct(
        private readonly ScannerQueue $scanner,
        private readonly DomainVerifier $verifier,
        private readonly SecurityLog $log,
        private readonly Plans $plans,
        private readonly Audit $audit,
        private readonly PlatformSettings $settings,
    ) {}

    /** Queues a scan for a verified asset, reusing one that is already queued or running. */
    public function start(Asset $asset, string $trigger): ?Scan
    {
        // Rule zero, plus: no scans for offboarded employees or for paused (unpaid) organizations.
        if (! $asset->isVerified() || $asset->offboarded_at !== null || ! $asset->ownerIsActive() || $this->plans->isPaused($asset->owner())) {
            return null;
        }

        // Instant switches from the back-office, and domains whose owners asked not to be scanned.
        $module = match ($asset->type) {
            AssetType::Domain => 'domain',
            AssetType::Username => 'footprint',
            default => 'breach',
        };
        if (! $this->settings->moduleEnabled($module)) {
            return null;
        }
        $domain = $asset->type === AssetType::Domain ? $asset->value : ($asset->type === AssetType::Email ? substr(strrchr($asset->value, '@'), 1) : null);
        if ($asset->type === AssetType::Domain && $this->settings->isDomainBlocked($domain)) {
            return null;
        }

        if ($asset->type === AssetType::Domain && ! $this->domainProofStillValid($asset)) {
            return null;
        }

        // Employee addresses are monitored on the strength of the company's domain proof: no proof, no scan.
        if ($asset->is_employee) {
            $domain = substr(strrchr($asset->value, '@'), 1);
            if (! $asset->organization->assets()->where('type', AssetType::Domain)->verified()->get()->contains('value', $domain)) {
                return null;
            }
        }

        // Account footprint is re-checked monthly (spec), not daily.
        if ($asset->type === AssetType::Username && $trigger === 'scheduled' && $asset->last_scanned_at?->gt(now()->subDays(30))) {
            return null;
        }

        $pending = $asset->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->first();
        if ($pending) {
            return $pending;
        }

        $scan = $asset->scans()->create([
            'user_id' => $asset->user_id,
            'organization_id' => $asset->organization_id,
            'trigger' => $trigger,
            'status' => ScanStatus::Queued,
        ]);

        if ($asset->type === AssetType::Domain) {
            $this->scanner->push($scan->id, $asset->value, $this->domainChecks($asset, $trigger), verified: true);
        } elseif ($asset->type === AssetType::Username) {
            $this->scanner->pushFootprint($scan->id, $asset->value);
        } else {
            ScanAsset::dispatch($scan);
        }

        return $scan;
    }

    /** Passive checks every time; light checks (they touch the site) at most weekly for monitoring scans. */
    private function domainChecks(Asset $asset, string $trigger): array
    {
        $light = $trigger !== 'scheduled' || $asset->last_light_scan_at === null || $asset->last_light_scan_at->lt(now()->subDays(7));

        return [...ScannerQueue::PASSIVE, ...($light ? ScannerQueue::LIGHT : [])];
    }

    /**
     * DNS / file proofs are re-checked at most once a day before scanning. If the record is gone,
     * scans stop at once and the owner is told.
     */
    private function domainProofStillValid(Asset $asset): bool
    {
        if (! in_array($asset->verification_method, ['dns', 'file'], true)
            || ($asset->last_verification_check_at && $asset->last_verification_check_at->gt(now()->subDay()))) {
            return true;
        }

        if ($this->verifier->stillValid($asset)) {
            $asset->update(['last_verification_check_at' => now()]);

            return true;
        }

        $asset->update(['status' => AssetStatus::Expired, 'last_verification_check_at' => now()]);
        if ($asset->organization) {
            Notification::send($asset->organization->members()->wherePivotIn('role', ['owner', 'admin'])->get(), new DomainVerificationLost($asset));
            $this->audit->record($asset->organization, 'asset.verification_lost', $asset->display_value);
        } else {
            $asset->user->notify(new DomainVerificationLost($asset));
            $this->log->record($asset->user, 'asset_verification_lost', ['asset' => $asset->display_value]);
        }

        return false;
    }
}
