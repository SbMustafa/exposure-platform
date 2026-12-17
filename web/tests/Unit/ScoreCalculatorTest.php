<?php

namespace Tests\Unit;

use App\Enums\FindingStatus;
use App\Enums\Severity;
use App\Models\Finding;
use App\Services\Findings\ScoreCalculator;
use Tests\TestCase;

class ScoreCalculatorTest extends TestCase
{
    private function finding(Severity $severity, FindingStatus $status = FindingStatus::New): Finding
    {
        return new Finding(['severity' => $severity, 'status' => $status]);
    }

    public function test_formula_matches_spec(): void
    {
        $calc = new ScoreCalculator;

        // 100 - (25 + 10 + 4 + 1) = 60
        $score = $calc->score(collect([
            $this->finding(Severity::Critical), $this->finding(Severity::High),
            $this->finding(Severity::Medium), $this->finding(Severity::Low), $this->finding(Severity::Info),
        ]));
        $this->assertSame(60, $score);
        $this->assertSame('C', $calc->grade($score));
    }

    public function test_accepted_risk_counts_half_and_fixed_counts_nothing(): void
    {
        $calc = new ScoreCalculator;

        $this->assertSame(95, $calc->score(collect([
            $this->finding(Severity::High, FindingStatus::AcceptedRisk),
            $this->finding(Severity::Critical, FindingStatus::Fixed),
            $this->finding(Severity::High, FindingStatus::FalsePositive),
        ])));
    }

    public function test_score_never_goes_below_zero(): void
    {
        $calc = new ScoreCalculator;
        $this->assertSame(0, $calc->score(collect(array_fill(0, 6, $this->finding(Severity::Critical)))));
        $this->assertSame('F', $calc->grade(0));
        $this->assertSame('A', $calc->grade(90));
    }
}
