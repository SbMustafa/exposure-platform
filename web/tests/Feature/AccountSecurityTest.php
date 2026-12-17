<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\User;
use App\Notifications\ConfirmAccountDeletion;
use App\Notifications\NewDeviceLogin;
use App\Services\ScanLauncher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function login(User $user, string $password = 'password', array $cookies = [])
    {
        return $this->withCookies($cookies)->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_logins_are_logged_and_a_new_device_triggers_an_alert(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // First device ever: no alert.
        $this->login($user)->assertRedirect('/tableau-de-bord');
        Notification::assertNothingSent();
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'type' => 'login']);

        // Another browser (no device cookie): alert.
        $this->post('/logout');
        $this->flushSession();
        $this->login($user)->assertRedirect('/tableau-de-bord');
        Notification::assertSentTo($user, NewDeviceLogin::class);
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'type' => 'login_new_device']);
    }

    public function test_failed_logins_require_the_anti_bot_check_after_five_attempts(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->login($user, 'wrong-password');
        }
        $this->app['auth']->forgetGuards();
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'type' => 'login_failed']);

        // Even the right password is refused without the check...
        // Past the 1-minute throttle, the anti-bot check is still required for this IP.
        $this->travel(2)->minutes();
        $this->login($user)->assertSessionHasErrors('email');
        $this->assertGuest();

        // ...and accepted with it.
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'pow' => $this->solvedPow()])->assertRedirect('/tableau-de-bord');
    }

    public function test_the_export_contains_the_users_data_and_only_theirs(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $asset = $user->assets()->create([...Asset::emailAttributes('mine@example.fr'), 'status' => AssetStatus::Verified]);
        $other->assets()->create([...Asset::emailAttributes('theirs@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($asset, 'manual');

        $json = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('account.export.json'))->assertOk()->streamedContent();
        $data = json_decode($json, true);

        $this->assertSame($user->email, $data['profile']['email']);
        $this->assertSame(['mine@example.fr'], array_column($data['assets'], 'value'));
        $this->assertNotEmpty($data['findings']);
        $this->assertStringNotContainsString('theirs@example.fr', $json);
        $this->assertStringNotContainsString('password', strtolower(json_encode($data['profile'])));
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $user = User::factory()->create();
        $asset = $user->assets()->create([...Asset::emailAttributes('mine@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($asset, 'manual');
        $user->findings()->first()->update(['title' => '=HYPERLINK("http://evil")']);

        $csv = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('account.export.csv'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_account_deletion_is_confirmed_by_email_then_deactivates_and_purges(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('account.delete.request'))->assertRedirect();
        Notification::assertSentTo($user, ConfirmAccountDeletion::class);

        // The emailed link only shows a confirmation page (mail scanners open links).
        $link = URL::temporarySignedRoute('account.delete.confirm', now()->addHour(), ['user' => $user->id]);
        $this->actingAs($user)->get($link)->assertOk();
        $this->assertNull($user->fresh()->deactivated_at);

        // Someone else's link does nothing.
        $this->actingAs($other)->delete(URL::temporarySignedRoute('account.delete', now()->addMinutes(5), ['user' => $user->id]))->assertNotFound();

        $this->actingAs($user)->delete(URL::temporarySignedRoute('account.delete', now()->addMinutes(5), ['user' => $user->id]))->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->deactivated_at);
        $this->assertGuest();

        // A deactivated account cannot sign in again.
        $this->login($user)->assertRedirect(route('login'));
        $this->assertGuest();

        // Purged after 30 days.
        $this->travel(31)->days();
        $this->artisan('accounts:purge')->assertSuccessful();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_quiet_hours_cross_midnight(): void
    {
        $user = User::factory()->make(['timezone' => 'Europe/Paris', 'quiet_start' => '22:00:00', 'quiet_end' => '07:00:00']);

        $this->assertTrue($user->inQuietHours(now()->setTimezone('Europe/Paris')->setTime(23, 30)));
        $this->assertTrue($user->inQuietHours(now()->setTimezone('Europe/Paris')->setTime(6, 59)));
        $this->assertFalse($user->inQuietHours(now()->setTimezone('Europe/Paris')->setTime(12, 0)));
    }

    public function test_the_interface_switches_to_english(): void
    {
        $this->withHeader('Accept-Language', 'en-GB,en;q=0.9')->get('/')->assertOk()->assertSee('Free scan');
        $this->get(route('locale', 'fr'))->assertRedirect();
        $this->get('/')->assertSee('Analyser gratuitement');
    }
}
