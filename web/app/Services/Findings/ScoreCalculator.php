<?php

namespace App\Services\Findings;

use App\Contracts\AssetOwner;
use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Models\ScoreSnapshot;
use Illuminate\Support\Collection;

/**
 * Exposure score from 0 to 100 (100 = nothing open):
 * score = max(0, 100 - (25C + 10H + 4M + L)), accepted risks count at half weight.
 */
final class ScoreCalculator
{
    /** Which module feeds which sub-score. */
    private const CATEGORIES = [
        'identity' => ['breach', 'password', 'stealer', 'paste', 'phone'],
        'accounts' => ['footprint'],
        'brokers' => ['broker', 'search'],
        'domain' => ['domain'],
    ];

    /** @param Collection<int, Finding> $findings */
    public function score(Collection $findings): int
    {
        $penalty = $findings->sum(fn (Finding $f) => $this->weight($f) * $f->severity->penalty());

        return (int) max(0, round(100 - $penalty));
    }

    public function grade(int $score): string
    {
        return match (true) {
            $score >= 90 => 'A',
            $score >= 75 => 'B',
            $score >= 60 => 'C',
            $score >= 40 => 'D',
            default => 'F',
        };
    }

    public function snapshot(AssetOwner $owner): ScoreSnapshot
    {
        $findings = $owner->findings()
            ->whereIn('status', [...FindingStatus::openValues(), FindingStatus::AcceptedRisk->value])
            ->whereHas('asset', fn ($a) => $a->whereNull('offboarded_at'))
            ->get(['id', 'module', 'severity', 'status', 'accepted_until']);

        $score = $this->score($findings);
        $counts = [];
        foreach (Severity::ordered() as $severity) {
            $counts[$severity->value] = $findings->filter(fn (Finding $f) => $f->severity === $severity && $f->status->isOpen())->count();
        }

        $subscores = [];
        foreach (self::CATEGORIES as $category => $modules) {
            $subscores[$category] = $this->score($findings->whereIn('module', $modules));
        }

        return $owner->scoreSnapshots()->create([
            'score' => $score,
            'grade' => $this->grade($score),
            'counts' => $counts,
            'subscores' => $subscores,
            'created_at' => now(),
        ]);
    }

    private function weight(Finding $f): float
    {
        if ($f->status->isOpen()) {
            return 1.0;
        }

        // An accepted risk counts half, until its expiry date (then it is reopened by the daily job).
        return $f->status === FindingStatus::AcceptedRisk ? 0.5 : 0.0;
    }
}
