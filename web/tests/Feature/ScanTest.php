<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\FindingStatus;
use App\Enums\ScanStatus;
use App\Jobs\ScanAsset;
use App\Models\Asset;
use App\Models\User;
use App\Services\Findings\Playbooks;
use App\Services\ScanLauncher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScanTest extends TestCase
{
    use RefreshDatabase;

    private function asset(User $user, string $email, AssetStatus $status = AssetStatus::Verified): Asset
    {
        return $user->assets()->create([...Asset::emailAttributes($email), 'status' => $status]);
    }

    public function test_a_scan_creates_findings_and_a_score(): void
    {
        $user = User::factory()->create();
        $asset = $this->asset($user, 'someone@example.fr');

        $scan = app(ScanLauncher::class)->start($asset, 'manual');

        $this->assertSame(ScanStatus::Completed, $scan->fresh()->status);
        $this->assertGreaterThan(0, $user->findings()->count());
        $this->assertTrue($user->findings()->first()->is_simulated);
        $this->assertNotNull($user->latestScore);
        $this->assertLessThan(100, $user->latestScore->score);
    }

    public function test_rescanning_does_not_duplicate_findings(): void
    {
        $user = User::factory()->create();
        $asset = $this->asset($user, 'someone@example.fr');

        app(ScanLauncher::class)->start($asset, 'manual');
        $count = $user->findings()->count();
        app(ScanLauncher::class)->start($asset, 'scheduled');

        $this->assertSame($count, $user->findings()->count());
    }

    public function test_an_address_with_no_breach_scores_100(): void
    {
        $user = User::factory()->create();
        app(ScanLauncher::class)->start($this->asset($user, 'clean@example.fr'), 'manual');

        $this->assertSame(0, $user->findings()->count());
        $this->assertSame(100, $user->latestScore->score);
        $this->assertSame('A', $user->latestScore->grade);
    }

    public function test_unverified_assets_are_never_scanned(): void
    {
        $user = User::factory()->create();
        $asset = $this->asset($user, 'someone@example.fr', AssetStatus::Pending);

        $this->assertNull(app(ScanLauncher::class)->start($asset, 'manual'));
        $this->assertSame(0, $asset->scans()->count());

        // Even if an asset expires after a scan was queued, the job refuses to run.
        $verified = $this->asset($user, 'other@example.fr');
        $verified->update(['status' => AssetStatus::Expired]);
        $scan = $verified->scans()->create(['user_id' => $user->id, 'trigger' => 'manual']);
        dispatch_sync(new ScanAsset($scan));

        $this->assertSame(ScanStatus::Failed, $scan->fresh()->status);
        $this->assertSame(0, $user->findings()->count());
    }

    public function test_ticking_every_step_resolves_a_finding_and_raises_the_score(): void
    {
        $user = User::factory()->create();
        app(ScanLauncher::class)->start($this->asset($user, 'someone@example.fr'), 'manual');
        $before = $user->latestScore->score;
        $finding = $user->findings()->first();

        foreach (app(Playbooks::class)->steps($finding->type) as $step) {
            $this->actingAs($user)->post(route('findings.steps', $finding), ['step' => $step['key']])->assertRedirect();
        }

        $this->assertSame(FindingStatus::Fixed, $finding->fresh()->status);
        $this->assertGreaterThan($before, $user->fresh()->latestScore->score);
    }

    public function test_accepting_a_risk_requires_a_reason_and_an_expiry(): void
    {
        $user = User::factory()->create();
        app(ScanLauncher::class)->start($this->asset($user, 'someone@example.fr'), 'manual');
        $finding = $user->findings()->first();

        $this->actingAs($user)->post(route('findings.status', $finding), ['status' => 'accepted_risk'])
            ->assertSessionHasErrors(['reason', 'until']);

        $this->actingAs($user)->post(route('findings.status', $finding), [
            'status' => 'accepted_risk', 'reason' => 'Compte fermé depuis longtemps', 'until' => now()->addMonth()->toDateString(),
        ])->assertRedirect();

        $this->assertSame(FindingStatus::AcceptedRisk, $finding->fresh()->status);
    }
}
