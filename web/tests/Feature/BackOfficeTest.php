<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\Organization;
use App\Models\StaffAuditLog;
use App\Models\User;
use App\Notifications\SupportAccessRequested;
use App\Services\PlatformSettings;
use App\Services\ScanLauncher;
use App\Support\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Tests\TestCase;

class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role = 'super_admin', bool $mfa = true): User
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $user->forceFill(['staff_role' => $role] + ($mfa ? ['two_factor_secret' => encrypt('SECRET'), 'two_factor_confirmed_at' => now()] : []))->save();

        return $user;
    }

    private function confirmed(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    public function test_the_back_office_is_invisible_to_customers(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->withSession($this->confirmed())->get(route('admin.dashboard'))->assertNotFound();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.dashboard'))->assertRedirect('/login');
    }

    public function test_staff_need_a_second_factor_and_a_password_confirmation(): void
    {
        $this->actingAs($this->staff(mfa: false))->withSession($this->confirmed())->get(route('admin.dashboard'))->assertRedirect(route('settings.security'));

        $admin = $this->staff();
        $this->flushSession();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('password.confirm'));
        $this->actingAs($admin)->withSession($this->confirmed())->get(route('admin.dashboard'))->assertOk()->assertSee('Back-office');
    }

    public function test_customer_data_is_only_visible_with_the_customers_approval_for_24_hours(): void
    {
        Notification::fake();
        $admin = $this->staff();
        $customer = User::factory()->create();
        $customer->assets()->create([...Asset::emailAttributes('secret@example.fr'), 'status' => AssetStatus::Verified]);
        $s = $this->confirmed();

        $this->actingAs($admin)->withSession($s)->get(route('admin.user', $customer))->assertOk()->assertDontSee('se••••@example.fr');

        $this->actingAs($admin)->withSession($s)->post(route('admin.user.access', $customer), ['reason' => 'Le client signale une erreur d’analyse'])->assertRedirect();
        Notification::assertSentTo($customer, SupportAccessRequested::class);
        $grant = $customer->supportGrants()->sole();

        // Another customer cannot answer for them.
        $this->actingAs(User::factory()->create())->post(route('support-access.decide', $grant), ['decision' => 'approve'])->assertNotFound();

        $this->actingAs($customer)->post(route('support-access.decide', $grant), ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($admin)->withSession($s)->get(route('admin.user', $customer))->assertSee('se••••@example.fr');
        $this->assertDatabaseHas('staff_audit_logs', ['action' => 'customer.data_viewed', 'target' => $customer->email]);

        // 24 hours later, it is closed again.
        $this->travel(25)->hours();
        $this->actingAs($admin)->withSession($this->confirmed())->get(route('admin.user', $customer))->assertDontSee('se••••@example.fr');
    }

    public function test_only_super_admins_suspend_and_suspended_accounts_are_locked_out(): void
    {
        $support = $this->staff('support');
        $admin = $this->staff();
        $customer = User::factory()->create();

        $this->actingAs($support)->withSession($this->confirmed())->post(route('admin.user.suspend', $customer), ['reason' => 'abus signalé'])->assertNotFound();
        $this->actingAs($admin)->withSession($this->confirmed())->post(route('admin.user.suspend', $customer), ['reason' => 'abus signalé'])->assertRedirect();
        $this->assertNotNull($customer->fresh()->suspended_at);

        $this->post('/logout');
        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse($customer->fresh()->isActive());
    }

    public function test_switching_a_module_off_stops_its_scans_at_once(): void
    {
        $admin = $this->staff();
        $customer = User::factory()->create();
        $asset = $customer->assets()->create([...Asset::emailAttributes('a@example.fr'), 'status' => AssetStatus::Verified]);

        $this->actingAs($admin)->withSession($this->confirmed())->post(route('admin.modules'), ['module' => 'breach', 'enabled' => 0])->assertRedirect();
        $this->assertNull(app(ScanLauncher::class)->start($asset, 'manual'));

        app(PlatformSettings::class)->set('module.breach', '1');
        $this->assertNotNull(app(ScanLauncher::class)->start($asset, 'manual'));
    }

    public function test_blocked_domains_cannot_be_added_nor_scanned(): void
    {
        $admin = $this->staff();
        $this->actingAs($admin)->withSession($this->confirmed())->post(route('admin.domains.block'), ['domain' => 'https://www.Opposant.fr', 'reason' => 'Opposition du propriétaire'])->assertRedirect();

        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'X']);
        $org->members()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([Workspace::SESSION_KEY => $org->id])
            ->post(route('assets.domains.store'), ['domain' => 'shop.opposant.fr'])->assertSessionHasErrors('domain');

        $this->post(route('free-scan.domain.store'), ['domain' => 'opposant.fr', 'pow' => $this->solvedPow()])->assertSessionHasErrors('domain');
    }

    public function test_the_staff_audit_log_is_append_only(): void
    {
        StaffAuditLog::record('test.action', 'x');
        $log = StaffAuditLog::sole();

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_the_staff_command_creates_an_account_with_a_one_time_password(): void
    {
        $this->artisan('staff:create', ['email' => 'Boss@Example.fr'])->assertSuccessful()->expectsOutputToContain('Password (shown once)');
        $user = User::where('email', 'boss@example.fr')->sole();
        $this->assertSame('super_admin', $user->staff_role);
        $this->assertTrue($user->hasVerifiedEmail());
    }
}
