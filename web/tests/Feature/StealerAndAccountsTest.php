<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\FindingStatus;
use App\Enums\OrgRole;
use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Http\Controllers\AssetController;
use App\Models\Asset;
use App\Models\Organization;
use App\Models\User;
use App\Services\Domain\ScannerQueue;
use App\Services\Findings\Playbooks;
use App\Services\Findings\StealerModule;
use App\Services\Footprint\FootprintProcessor;
use App\Services\ScanLauncher;
use App\Services\Stealer\StealerRecord;
use App\Services\Stealer\StealerSource;
use App\Support\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixedStealerSource implements StealerSource
{
    public function __construct(public array $records = [], public bool $fail = false) {}

    public function forEmail(string $email): array
    {
        if ($this->fail) {
            throw new \RuntimeException('down');
        }

        return $this->records;
    }

    public function forDomain(string $domain): ?array
    {
        return null;
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function name(): string
    {
        return 'test';
    }
}

class RecordingScannerQueue extends ScannerQueue
{
    public array $jobs = [];

    public function push(string $id, string $domain, array $checks, bool $verified): void
    {
        $this->jobs[] = compact('id', 'domain');
    }

    public function pushFootprint(string $id, string $username): void
    {
        $this->jobs[] = compact('id', 'username');
    }
}

class StealerAndAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function infection(int $daysAgo): StealerRecord
    {
        return new StealerRecord(CarbonImmutable::now()->subDays($daysAgo), 'RedLine', 'Windows 10', 2, 30, ['google.com']);
    }

    private function emailAsset(User $user, string $email = 'moi@example.fr'): Asset
    {
        return $user->assets()->create([...Asset::emailAttributes($email), 'status' => AssetStatus::Verified]);
    }

    public function test_a_recent_infection_is_critical_and_an_old_one_high(): void
    {
        $module = new StealerModule(new FixedStealerSource);
        $this->assertSame(Severity::Critical, $module->severityFor($this->infection(30)));
        $this->assertSame(Severity::High, $module->severityFor($this->infection(200)));
    }

    public function test_stealer_logs_become_findings_without_keeping_secrets(): void
    {
        $this->app->instance(StealerSource::class, new FixedStealerSource([$this->infection(10)]));
        $user = User::factory()->create();
        app(ScanLauncher::class)->start($this->emailAsset($user), 'manual');

        $finding = $user->findings()->where('module', 'stealer')->sole();
        $this->assertSame(Severity::Critical, $finding->severity);
        $this->assertSame('RedLine', $finding->evidence['malware']);
        $this->assertArrayNotHasKey('top_passwords', $finding->evidence);
        // Remediation order from the spec: clean the device before changing passwords.
        $steps = array_column(app(Playbooks::class)->steps('stealer_log'), 'key');
        $this->assertSame(['clean', 'passwords', 'sessions', 'forwarding', 'mfa'], $steps);
    }

    public function test_a_stealer_provider_outage_does_not_break_the_scan_nor_resolve_anything(): void
    {
        $this->app->instance(StealerSource::class, new FixedStealerSource([$this->infection(10)]));
        $user = User::factory()->create();
        $asset = $this->emailAsset($user);
        app(ScanLauncher::class)->start($asset, 'manual');

        $this->app->instance(StealerSource::class, new FixedStealerSource(fail: true));
        $scan = app(ScanLauncher::class)->start($asset, 'manual');

        $this->assertSame(ScanStatus::Completed, $scan->fresh()->status);
        $this->assertSame(FindingStatus::New, $user->findings()->where('module', 'stealer')->sole()->status);
    }

    public function test_companies_never_see_the_device_details_of_an_employee(): void
    {
        $this->app->instance(StealerSource::class, new FixedStealerSource([$this->infection(10)]));
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'X']);
        $org->members()->attach($owner->id, ['role' => OrgRole::Owner->value]);
        $org->assets()->create([...Asset::domainAttributes('example.fr'), 'status' => AssetStatus::Verified, 'verification_method' => 'dns', 'last_verification_check_at' => now()]);
        $employee = $org->assets()->create([...Asset::emailAttributes('rh@example.fr'), 'is_employee' => true, 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($employee, 'manual');

        $evidence = $org->findings()->where('module', 'stealer')->sole()->evidence;
        $this->assertArrayNotHasKey('operating_system', $evidence);
        $this->assertArrayNotHasKey('websites', $evidence);
    }

    public function test_a_username_is_searched_on_attestation_with_a_monthly_cap(): void
    {
        $queue = new RecordingScannerQueue;
        $this->app->instance(ScannerQueue::class, $queue);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('assets.usernames.store'), ['username' => '../etc', 'attest' => '1'])->assertSessionHasErrors('username');
        // No attestation, no search.
        $this->actingAs($user)->post(route('assets.usernames.store'), ['username' => 'jdupont'])->assertSessionHasErrors('attest');
        $this->assertSame([], $queue->jobs);

        $this->actingAs($user)->post(route('assets.usernames.store'), ['username' => 'jdupont', 'attest' => '1'])->assertRedirect();
        $asset = $user->assets()->sole();
        $this->assertSame(AssetStatus::Verified, $asset->status);
        $this->assertSame('attestation', $asset->verification_method);
        $this->assertSame('jdupont', $queue->jobs[0]['username']);
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'type' => 'asset_attested']);

        // Adding and removing names in a loop to look people up is capped.
        for ($i = 2; $i <= AssetController::USERNAME_ADDS_PER_MONTH; $i++) {
            $this->travel(2)->minutes(); // past the per-minute limit, still within the month
            $user->assets()->where('type', 'username')->delete();
            $this->actingAs($user)->post(route('assets.usernames.store'), ['username' => "nom{$i}", 'attest' => '1'])->assertRedirect();
        }
        $this->travel(2)->minutes();
        $user->assets()->where('type', 'username')->delete();
        $this->actingAs($user)->post(route('assets.usernames.store'), ['username' => 'encore', 'attest' => '1'])->assertSessionHasErrors('username');
    }

    public function test_found_profiles_become_forgotten_accounts_and_unknown_answers_resolve_nothing(): void
    {
        $this->app->instance(ScannerQueue::class, new RecordingScannerQueue);
        $user = User::factory()->create();
        $asset = $user->assets()->create([...Asset::usernameAttributes('jdupont'), 'status' => AssetStatus::Verified]);
        $processor = app(FootprintProcessor::class);
        $payload = fn (array $accounts) => ['status' => 'completed', 'username' => 'jdupont', 'results' => ['footprint' => ['accounts' => $accounts, 'sites_checked' => 3]]];

        $processor->process(app(ScanLauncher::class)->start($asset, 'manual'), $payload([
            ['site' => 'GitHub', 'category' => 'professional', 'profile_url' => 'https://github.com/jdupont', 'delete_url' => 'https://github.com/settings/admin', 'exists' => true],
            ['site' => 'Steam', 'category' => 'gaming', 'profile_url' => 'javascript:alert(1)', 'delete_url' => null, 'exists' => true],
            ['site' => 'Reddit', 'category' => 'social', 'exists' => false],
        ]));
        $this->assertSame(2, $user->findings()->where('type', 'forgotten_account')->count());
        $steam = $user->findings()->get()->first(fn ($f) => $f->evidence['site'] === 'Steam');
        $this->assertNull($steam->evidence['profile_url'] ?? null, 'only https links are kept');

        // Next month: GitHub did not answer (unknown), Steam profile is gone.
        $processor->process(app(ScanLauncher::class)->start($asset, 'manual'), $payload([
            ['site' => 'GitHub', 'category' => 'professional', 'exists' => null],
            ['site' => 'Steam', 'category' => 'gaming', 'exists' => false],
        ]));
        $statuses = $user->findings()->get()->mapWithKeys(fn ($f) => [$f->evidence['site'] => $f->status]);
        $this->assertSame(FindingStatus::New, $statuses['GitHub'], 'an unanswered site is not a deleted account');
        $this->assertSame(FindingStatus::Fixed, $statuses['Steam']);

        $this->actingAs($user)->get(route('accounts.index'))->assertOk()->assertSee('GitHub')->assertSee('https://github.com/settings/admin');
    }

    public function test_usernames_belong_to_the_personal_space(): void
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'X']);
        $org->members()->attach($owner->id, ['role' => OrgRole::Owner->value]);

        $this->actingAs($owner)->withSession([Workspace::SESSION_KEY => $org->id])
            ->post(route('assets.usernames.store'), ['username' => 'jdupont', 'attest' => '1'])->assertSessionHasErrors('username');
    }

    public function test_a_pending_username_shows_the_attestation_form_and_not_a_fake_empty_result(): void
    {
        $queue = new RecordingScannerQueue;
        $this->app->instance(ScannerQueue::class, $queue);
        $user = User::factory()->create(['locale' => 'fr']);
        $asset = $user->assets()->create([...Asset::usernameAttributes('ancien'), 'status' => AssetStatus::Pending]);

        $this->actingAs($user)->get(route('assets.show', $asset))->assertOk()
            ->assertSee('Lancer la recherche')->assertDontSee('Aucun profil public trouvé');

        $this->actingAs($user)->post(route('assets.attest', $asset))->assertSessionHasErrors('attest');
        $this->assertSame([], $queue->jobs);

        $this->actingAs($user)->post(route('assets.attest', $asset), ['attest' => '1'])->assertRedirect();
        $this->assertSame(AssetStatus::Verified, $asset->fresh()->status);
        $this->assertSame('ancien', $queue->jobs[0]['username']);
    }

    public function test_account_confidence_uses_the_identity_profile(): void
    {
        $this->app->instance(ScannerQueue::class, new RecordingScannerQueue);
        $user = User::factory()->create(['locale' => 'fr', 'identity_profile' => ['first_name' => 'Mostafa', 'last_name' => 'Sbahi']]);
        $asset = $user->assets()->create([...Asset::usernameAttributes('msbahi'), 'status' => AssetStatus::Verified]);

        app(FootprintProcessor::class)->process(app(ScanLauncher::class)->start($asset, 'manual'), [
            'status' => 'completed', 'username' => 'msbahi', 'results' => ['footprint' => ['sites_checked' => 3, 'accounts' => [
                ['site' => 'GitHub', 'category' => 'professional', 'profile_url' => 'https://github.com/msbahi', 'exists' => true, 'display_name' => 'Mostafa Sbahi'],
                ['site' => 'Steam', 'category' => 'gaming', 'exists' => true, 'display_name' => 'xXDarkGamerXx'],
                ['site' => 'Reddit', 'category' => 'social', 'exists' => true],
            ]]],
        ]);

        $byName = $user->findings()->get()->mapWithKeys(fn ($f) => [$f->evidence['site'] => $f->evidence['confidence'] ?? null]);
        $this->assertSame('high', $byName['GitHub']);
        $this->assertSame('low', $byName['Steam']);
        $this->assertSame('unknown', $byName['Reddit']);
    }
}
