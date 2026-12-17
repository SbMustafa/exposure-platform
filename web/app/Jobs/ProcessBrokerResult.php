<?php

namespace App\Jobs;

use App\Enums\RemovalMethod;
use App\Enums\RemovalType;
use App\Models\BrokerListing;
use App\Models\DataBroker;
use App\Models\RemovalRequest;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Turns a broker-scan result into broker listings for the user the scan belonged to. The user's own
 * confirmation (me / not-me) is preserved across re-scans; only the scan-derived fields are refreshed.
 */
class ProcessBrokerResult implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public string $key, public array $payload)
    {
        $this->onQueue('scans');
    }

    public function handle(): void
    {
        $userId = Cache::pull("broker-scan:{$this->key}");
        if (! $userId || ! ($user = User::find($userId))) {
            return;
        }

        foreach ($this->payload['results']['broker']['listings'] ?? [] as $listing) {
            $brokerId = $listing['broker_id'] ?? null;
            if (! $brokerId) {
                continue;
            }

            $confidence = $listing['confidence'] ?? 'unknown';
            $existing = BrokerListing::where('user_id', $user->id)->where('data_broker_id', $brokerId)->first();
            BrokerListing::updateOrCreate(
                ['user_id' => $user->id, 'data_broker_id' => $brokerId],
                [
                    'confidence' => $confidence,
                    'matched' => (bool) ($listing['matched'] ?? false),
                    'result_url' => $listing['url'] ?? null,
                    'checked_at' => now(),
                    // Keep the user's decision; a dismissed/confirmed listing stays as they left it.
                    'status' => $existing?->status ?? 'candidate',
                ],
            );

            if ((bool) ($listing['matched'] ?? false) && in_array($confidence, ['high', 'medium'], true)) {
                $this->handleReappearance($user, (int) $brokerId);
            }
        }
    }

    /**
     * A listing that comes back after we already got it removed, per spec, opens a new erasure request
     * automatically — but only with an active mandate and when none is already in flight for that broker.
     */
    private function handleReappearance(User $user, int $brokerId): void
    {
        if (! $user->hasActiveMandate()) {
            return;
        }
        $base = RemovalRequest::where('user_id', $user->id)->where('data_broker_id', $brokerId);
        $wasRemoved = (clone $base)->where('status', 'completed')->exists();
        $alreadyOpen = (clone $base)->open()->exists();
        if (! $wasRemoved || $alreadyOpen) {
            return;
        }

        $broker = DataBroker::find($brokerId);
        $request = $user->removalRequests()->create([
            'data_broker_id' => $brokerId,
            'target_name' => $broker?->name ?? __('courtier'),
            'type' => RemovalType::Erasure,
            'method' => $broker?->removal_method ?? RemovalMethod::Email,
            'legal_basis' => RemovalType::Erasure->legalBasis(),
        ]);
        $request->record('reappeared', 'auto');
    }
}
