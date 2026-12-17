<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\Severity;
use App\Models\Asset;
use App\Models\User;
use App\Notifications\FindingsDigest;
use App\Notifications\NewFindingsAlert;
use App\Services\ScanLauncher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AlertsTest extends TestCase
{
    use RefreshDatabase;

    private function scannedUser(array $attributes = [], string $trigger = 'scheduled'): User
    {
        $user = User::factory()->create($attributes);
        $asset = $user->assets()->create([...Asset::emailAttributes('someone@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($asset, $trigger);

        return $user;
    }

    public function test_the_first_scan_does_not_send_alerts(): void
    {
        Notification::fake();
        $user = $this->scannedUser(trigger: 'asset_verified');

        Notification::assertNothingSent();
        $this->assertSame(0, $user->findings()->whereNull('alerted_at')->count());
    }

    public function test_monitoring_sends_one_grouped_alert_for_urgent_findings(): void
    {
        Notification::fake();
        $user = $this->scannedUser();

        Notification::assertSentToTimes($user, NewFindingsAlert::class, 1);
        $this->assertSame(0, $user->findings()->whereIn('severity', [Severity::Critical, Severity::High])->whereNull('alerted_at')->count());
    }

    public function test_quiet_hours_hold_high_alerts_until_they_end(): void
    {
        Notification::fake();
        $this->travelTo(now()->setTimezone('Europe/Paris')->setTime(23, 0));
        $user = $this->scannedUser(['quiet_start' => '22:00', 'quiet_end' => '07:00', 'quiet_bypass_critical' => false]);
        Notification::assertNothingSent();

        $this->travelTo(now()->setTimezone('Europe/Paris')->addDay()->setTime(9, 0));
        $this->artisan('alerts:dispatch')->assertSuccessful();
        Notification::assertSentTo($user, NewFindingsAlert::class);
    }

    public function test_medium_and_low_findings_go_to_the_digest(): void
    {
        Notification::fake();
        $this->travelTo(now()->setTimezone('Europe/Paris')->setTime(10, 0));
        $user = $this->scannedUser();
        $pending = $user->findings()->whereNull('alerted_at')->count();
        $this->assertGreaterThan(0, $pending);

        $this->artisan('alerts:dispatch')->assertSuccessful();
        Notification::assertSentTo($user, FindingsDigest::class);
        $this->assertSame(0, $user->findings()->whereNull('alerted_at')->count());

        // Not twice in the same day.
        $this->artisan('alerts:dispatch');
        Notification::assertSentToTimes($user, FindingsDigest::class, 1);
    }
}
