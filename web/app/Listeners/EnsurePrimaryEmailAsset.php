<?php

namespace App\Listeners;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\User;
use App\Services\ScanLauncher;
use App\Support\LookupHash;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;

/** Confirming the sign-up email makes it the first verified asset, and starts its first scan. */
class EnsurePrimaryEmailAsset
{
    public function __construct(private readonly ScanLauncher $scans) {}

    public function handle(Registered|Verified $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || ! $user->hasVerifiedEmail()) {
            return;
        }

        $asset = $user->assets()->firstOrNew([
            'type' => 'email',
            'value_hash' => LookupHash::email($user->email),
        ], Asset::emailAttributes($user->email));

        if (! $asset->isVerified()) {
            $asset->fill([
                'status' => AssetStatus::Verified,
                'verified_at' => now(),
                'reverify_at' => now()->addMonths(12),
            ])->save();

            $this->scans->start($asset, 'asset_verified');
        }
    }
}
