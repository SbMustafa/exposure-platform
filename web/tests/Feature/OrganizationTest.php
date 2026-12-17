<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\OrgRole;
use App\Models\Asset;
use App\Models\DataBroker;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\FindingAssigned;
use App\Notifications\FindingDueReminder;
use App\Notifications\FindingsDigest;
use App\Notifications\NewFindingsAlert;
use App\Notifications\OrganizationInvitation;
use App\Services\AlertDispatcher;
use App\Services\Domain\DnsResolver;
use App\Services\Reports\ReportBuilder;
use App\Services\ScanLauncher;
use App\Support\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    private function org(User $owner, string $name = 'Exemple SAS'): Organization
    {
        $org = Organization::create(['name' => $name]);
        $org->members()->attach($owner->id, ['role' => OrgRole::Owner->value]);

        return $org;
    }

    private function member(Organization $org, OrgRole $role): User
    {
        $user = User::factory()->create();
        $org->members()->attach($user->id, ['role' => $role->value]);

        return $user;
    }

    private function in(Organization $org): array
    {
        return [Workspace::SESSION_KEY => $org->id];
    }

    private function verifiedDomain(Organization $org, string $domain = 'exemple.fr'): Asset
    {
        return $org->assets()->create([...Asset::domainAttributes($domain), 'status' => AssetStatus::Verified, 'verification_method' => 'dns', 'last_verification_check_at' => now()]);
    }

    private function orgWithFindings(): array
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $this->verifiedDomain($org);
        $employee = $org->assets()->create([...Asset::emailAttributes('compta@exemple.fr'), 'is_employee' => true, 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($employee, 'manual');

        return [$owner, $org, $employee];
    }

    public function test_creating_an_organization_makes_the_creator_owner_and_switches_to_it(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('org.store'), ['name' => 'Exemple SAS'])->assertRedirect(route('dashboard'))
            ->assertSessionHas(Workspace::SESSION_KEY);

        $org = Organization::sole();
        $this->assertSame(OrgRole::Owner, $org->roleOf($user));
        $this->assertTrue($org->trial_ends_at->isFuture());
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $org->id, 'action' => 'organization.created']);
    }

    public function test_personal_and_company_data_never_mix(): void
    {
        [$owner, $org] = $this->orgWithFindings();
        $personal = $owner->assets()->create([...Asset::emailAttributes('moi@perso.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($personal, 'manual');

        $orgFinding = $org->findings()->first();
        $personalFinding = $owner->findings()->first();
        $this->assertNotNull($orgFinding);
        $this->assertNotNull($personalFinding);
        $this->assertNull($orgFinding->user_id);
        $this->assertNull($personalFinding->organization_id);

        // Personal space lists only personal findings, company space only company findings.
        $this->actingAs($owner)->get(route('findings.index'))->assertSee('mo•@perso.fr')->assertDontSee('co••••@exemple.fr');
        $this->actingAs($owner)->withSession($this->in($org))->get(route('findings.index'))->assertSee('co••••@exemple.fr')->assertDontSee('mo•@perso.fr');
        // Personal export does not contain company data.
        $json = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->get(route('account.export.json'))->streamedContent();
        $this->assertStringNotContainsString('compta@exemple.fr', $json);
    }

    public function test_outsiders_get_404_on_everything_of_an_organization(): void
    {
        [$owner, $org, $employee] = $this->orgWithFindings();
        $finding = $org->findings()->first();
        $outsider = User::factory()->create();
        $otherOrg = $this->org($outsider, 'Autre');

        $this->actingAs($outsider)->get(route('findings.show', $finding))->assertNotFound();
        $this->actingAs($outsider)->withSession($this->in($otherOrg))->get(route('findings.show', $finding))->assertNotFound();
        $this->actingAs($outsider)->withSession($this->in($otherOrg))->post(route('assets.scan', $employee))->assertNotFound();
        $this->actingAs($outsider)->withSession($this->in($otherOrg))->post(route('findings.bulk'), ['ids' => [$finding->id], 'action' => 'false_positive', 'reason' => 'pas chez nous'])->assertRedirect();
        $this->assertNotSame('false_positive', $finding->fresh()->status->value, 'bulk actions only touch the workspace’s own findings');

        // Forcing the session onto an organization you do not belong to falls back to the personal space.
        $this->actingAs($outsider)->withSession($this->in($org))->get(route('findings.index'))->assertDontSee('co••••@exemple.fr');
    }

    public function test_permissions_follow_the_role_table(): void
    {
        [$owner, $org, $employee] = $this->orgWithFindings();
        $finding = $org->findings()->first();
        $viewer = $this->member($org, OrgRole::Viewer);
        $analyst = $this->member($org, OrgRole::Analyst);
        $admin = $this->member($org, OrgRole::Admin);
        $s = $this->in($org);

        // Viewer: executive dashboard and summary only.
        $this->actingAs($viewer)->withSession($s)->get(route('dashboard'))->assertOk();
        $this->actingAs($viewer)->withSession($s)->get(route('org.reports.download', 'executive'))->assertOk();
        $this->actingAs($viewer)->withSession($s)->get(route('findings.index'))->assertForbidden();
        $this->actingAs($viewer)->withSession($s)->get(route('findings.show', $finding))->assertForbidden();
        $this->actingAs($viewer)->withSession($s)->get(route('org.reports.download', 'technical'))->assertForbidden();
        $this->actingAs($viewer)->withSession($s)->post(route('assets.scan', $employee))->assertForbidden();

        // Analyst: findings and scans, not assets nor members.
        $this->actingAs($analyst)->withSession($s)->get(route('findings.show', $finding))->assertOk();
        $this->actingAs($analyst)->withSession($s)->post(route('findings.comment', $finding), ['body' => 'Je regarde'])->assertRedirect();
        $this->actingAs($analyst)->withSession($s)->post(route('assets.domains.store'), ['domain' => 'autre.fr'])->assertForbidden();
        $this->actingAs($analyst)->withSession($s)->get(route('org.members'))->assertForbidden();
        $this->actingAs($analyst)->withSession($s)->get(route('org.audit'))->assertForbidden();

        // Admin: members and assets, but not billing nor deletion.
        $this->actingAs($admin)->withSession($s)->get(route('org.members'))->assertOk();
        $this->actingAs($admin)->withSession($s)->get(route('org.audit'))->assertOk();
        $this->actingAs($admin)->withSession($s)->get(route('billing.show'))->assertForbidden();
        $this->actingAs($admin)->withSession([...$s, 'auth.password_confirmed_at' => time()])->delete(route('org.destroy'), ['confirm_name' => 'Exemple SAS'])->assertForbidden();
        // An admin cannot demote or remove the owner.
        $this->actingAs($admin)->withSession($s)->put(route('org.members.role', $owner), ['role' => 'viewer'])->assertStatus(422);
        $this->actingAs($admin)->withSession($s)->delete(route('org.members.remove', $owner))->assertStatus(422);
        // Nobody can be granted "owner" through a role change.
        $this->actingAs($admin)->withSession($s)->put(route('org.members.role', $analyst), ['role' => 'owner'])->assertSessionHasErrors('role');

        $this->actingAs($owner)->withSession($s)->get(route('billing.show'))->assertOk();
    }

    public function test_invitations_only_work_for_the_invited_address(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $this->actingAs($owner)->withSession($this->in($org))->post(route('org.invite'), ['email' => 'Nouveau@Exemple.fr', 'role' => 'analyst'])->assertRedirect();

        $token = null;
        Notification::assertSentOnDemand(OrganizationInvitation::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $intruder = User::factory()->create(['email' => 'intrus@exemple.fr']);
        $this->actingAs($intruder)->get(route('invitations.accept', $token))->assertRedirect(route('dashboard'))->assertSessionHasErrors('invitation');
        $this->assertNull($org->roleOf($intruder));

        $invitee = User::factory()->create(['email' => 'nouveau@exemple.fr']);
        $this->actingAs($invitee)->get(route('invitations.accept', $token))->assertRedirect(route('dashboard'));
        $this->assertSame(OrgRole::Analyst, $org->roleOf($invitee));

        // Single use.
        $this->actingAs($invitee)->get(route('invitations.accept', $token))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $org->id, 'action' => 'member.joined']);
    }

    public function test_ownership_transfer_requires_the_password_and_an_existing_member(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $admin = $this->member($org, OrgRole::Admin);

        $this->actingAs($owner)->withSession($this->in($org))->post(route('org.transfer'), ['user_id' => $admin->id, 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame(OrgRole::Owner, $org->roleOf($owner));

        $this->actingAs($owner)->withSession($this->in($org))->post(route('org.transfer'), ['user_id' => $admin->id, 'password' => 'password'])->assertRedirect();
        $this->assertSame(OrgRole::Owner, $org->roleOf($admin));
        $this->assertSame(OrgRole::Admin, $org->roleOf($owner));
    }

    public function test_an_owner_cannot_delete_their_account_while_owning_an_organization(): void
    {
        $owner = User::factory()->create();
        $this->org($owner);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->post(route('account.delete.request'))->assertSessionHasErrors('account');
    }

    public function test_employees_only_on_verified_domains_and_offboarding_stops_monitoring(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $s = $this->in($org);

        // No verified domain yet: nothing is imported.
        $this->actingAs($owner)->withSession($s)->post(route('org.employees.import'), ['emails' => 'a@exemple.fr'])->assertSessionHasErrors('emails');

        $this->verifiedDomain($org);
        $this->actingAs($owner)->withSession($s)->post(route('org.employees.import'), [
            'emails' => "marie@exemple.fr;Marie Dupont\nsomeone@gmail.com\nmarie@exemple.fr\n=cmd@exemple.fr",
        ])->assertRedirect();

        $employees = $org->assets()->where('is_employee', true)->get();
        $this->assertSame(['marie@exemple.fr'], $employees->pluck('value')->all(), 'only the verified domain, no duplicates');
        $marie = $employees->first();
        $this->assertSame('Marie Dupont', $marie->label);
        $this->assertGreaterThan(0, $marie->findings()->count());

        $this->actingAs($owner)->withSession($s)->post(route('org.employees.offboard', $marie))->assertRedirect();
        $this->assertNotNull($marie->fresh()->offboarded_at);
        $this->assertSame(0, $org->findings()->open()->count(), 'offboarded findings no longer count');
        $this->assertNull(app(ScanLauncher::class)->start($marie->fresh(), 'scheduled'));

        $this->travel(31)->days();
        $this->artisan('retention:prune');
        $this->assertDatabaseMissing('assets', ['id' => $marie->id]);
    }

    public function test_assignment_comments_and_audit_trail(): void
    {
        [$owner, $org] = $this->orgWithFindings();
        $analyst = $this->member($org, OrgRole::Analyst);
        $outsider = User::factory()->create();
        $finding = $org->findings()->first();
        $s = $this->in($org);

        $this->actingAs($owner)->withSession($s)->post(route('findings.assign', $finding), ['assignee_id' => $outsider->id])->assertStatus(422);
        $this->actingAs($owner)->withSession($s)->post(route('findings.assign', $finding), ['assignee_id' => $analyst->id, 'due_on' => now()->addWeek()->toDateString()])->assertRedirect();
        $this->assertSame($analyst->id, $finding->fresh()->assignee_id);

        $this->actingAs($analyst)->withSession($s)->post(route('findings.comment', $finding), ['body' => '<script>alert(1)</script> corrigé lundi'])->assertRedirect();
        $this->actingAs($analyst)->withSession($s)->get(route('findings.show', $finding))
            ->assertSee('corrigé lundi')->assertDontSee('<script>alert(1)</script>', false);

        $actions = $org->auditLogs()->pluck('action')->all();
        $this->assertContains('finding.assigned', $actions);
        $this->assertContains('finding.commented', $actions);

        $csv = $this->actingAs($owner)->withSession($s)->get(route('org.audit', ['format' => 'csv']))->streamedContent();
        $this->assertStringContainsString('finding.assigned', $csv);
    }

    public function test_pdf_reports_are_generated(): void
    {
        [$owner, $org] = $this->orgWithFindings();
        $s = $this->in($org);

        foreach (['executive', 'technical'] as $kind) {
            $response = $this->actingAs($owner)->withSession($s)->get(route('org.reports.download', $kind))->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_org_alerts_go_to_members_who_can_act(): void
    {
        Notification::fake();
        [$owner, $org, $employee] = $this->orgWithFindings();
        $viewer = $this->member($org, OrgRole::Viewer);
        $analyst = $this->member($org, OrgRole::Analyst);
        $org->findings()->update(['alerted_at' => null, 'severity' => 'high']);

        app(AlertDispatcher::class)->flushUrgent($org);

        Notification::assertSentTo([$owner, $analyst], NewFindingsAlert::class);
        Notification::assertNotSentTo($viewer, NewFindingsAlert::class);
    }

    /** Resolves every host to the given IPs, so SafeHttp's SSRF guard sees a public (or private) target. */
    private function fakeDns(string $ip): void
    {
        $this->app->instance(DnsResolver::class, new class($ip) extends DnsResolver
        {
            public function __construct(private string $ip) {}

            public function ipv4(string $name): array
            {
                return [$this->ip];
            }
        });
    }

    private function withWebhook(Organization $org, string $type = 'slack', ?string $url = null): void
    {
        $org->forceFill([
            'alert_webhook_type' => $type,
            'alert_webhook_url' => $url ?? ($type === 'teams'
                ? 'https://acme.webhook.office.com/webhookb2/abc'
                : 'https://hooks.slack.com/services/T000/B000/xyz'),
        ])->save();
    }

    public function test_org_webhook_fires_on_urgent_findings_and_carries_no_exposed_data(): void
    {
        Notification::fake();
        Http::fake(['hooks.slack.com/*' => Http::response('ok', 200)]);
        $this->fakeDns('93.184.216.34'); // public

        [$owner, $org] = $this->orgWithFindings();
        $this->withWebhook($org);
        $org->findings()->update(['alerted_at' => null, 'severity' => 'high']);

        app(AlertDispatcher::class)->flushUrgent($org->fresh());

        Http::assertSent(function (Request $r) {
            return str_starts_with($r->url(), 'https://hooks.slack.com/')
                && $r->method() === 'POST'
                && str_contains($r->body(), 'Exemple SAS')
                && ! str_contains($r->body(), 'compta@exemple.fr'); // the exposed value never leaves
        });
        $this->assertNull($org->fresh()->alert_webhook_failing_since);
    }

    public function test_org_webhook_to_a_private_host_is_refused_and_recorded(): void
    {
        Notification::fake();
        $this->fakeDns('10.0.0.5'); // internal — SSRF guard must refuse it

        [$owner, $org] = $this->orgWithFindings();
        $this->withWebhook($org);
        $org->findings()->update(['alerted_at' => null, 'severity' => 'high']);

        app(AlertDispatcher::class)->flushUrgent($org->fresh()); // must not throw

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'hooks.slack.com'));
        $this->assertNotNull($org->fresh()->alert_webhook_failing_since);
    }

    public function test_org_digest_is_pushed_to_the_webhook_without_exposed_data(): void
    {
        Notification::fake();
        Http::fake(['hooks.slack.com/*' => Http::response('ok', 200)]);
        $this->fakeDns('93.184.216.34');
        $this->travelTo(Carbon::create(2026, 6, 15, 10, 0)); // daytime, past the 8 am gate

        [$owner, $org] = $this->orgWithFindings();
        $this->withWebhook($org);
        $org->findings()->update(['alerted_at' => null, 'severity' => 'medium']);

        $this->assertTrue(app(AlertDispatcher::class)->sendDigestIfDue($org->fresh()));

        Http::assertSent(function (Request $r) {
            return str_starts_with($r->url(), 'https://hooks.slack.com/')
                && str_contains($r->body(), 'Exemple SAS')
                && ! str_contains($r->body(), 'compta@exemple.fr'); // the exposed value never leaves
        });
        Notification::assertSentTo($owner, FindingsDigest::class);
    }

    public function test_webhook_url_must_match_a_known_provider_host(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $base = ['name' => $org->name, 'digest_frequency' => 'daily'];

        $this->actingAs($owner)->withSession($this->in($org))
            ->put(route('org.update'), [...$base, 'alert_webhook_type' => 'slack', 'alert_webhook_url' => 'https://evil.example.com/x'])
            ->assertSessionHasErrors('alert_webhook_url');
        $this->assertFalse($org->fresh()->hasWebhook());

        $this->actingAs($owner)->withSession($this->in($org))
            ->put(route('org.update'), [...$base, 'alert_webhook_type' => 'slack', 'alert_webhook_url' => 'https://hooks.slack.com/services/T/B/x'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($org->fresh()->hasWebhook());
        $this->assertSame('https://hooks.slack.com/services/T/B/x', $org->fresh()->alert_webhook_url);
    }

    public function test_test_button_sends_a_message_to_the_channel(): void
    {
        Http::fake(['hooks.slack.com/*' => Http::response('ok', 200)]);
        $this->fakeDns('93.184.216.34');

        $owner = User::factory()->create();
        $org = $this->org($owner);
        $this->withWebhook($org);

        $this->actingAs($owner)->withSession($this->in($org))
            ->post(route('org.webhook.test'))->assertRedirect();

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://hooks.slack.com/'));
    }

    private function addFinding(Organization $org, Asset $asset, string $severity): void
    {
        $org->findings()->create([
            'asset_id' => $asset->id, 'module' => 'breach', 'type' => 'breach_no_password',
            'fingerprint' => 'fp-'.$severity.'-'.uniqid(), 'severity' => $severity, 'status' => 'new',
            'title' => 'Exposition', 'summary' => 'Détail', 'source' => 'test', 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    public function test_msp_console_lists_the_users_organizations_worst_first(): void
    {
        $owner = User::factory()->create();
        $clean = $this->org($owner, 'Client Sain');
        $exposed = $this->org($owner, 'Client Exposé');
        $this->addFinding($exposed, $this->verifiedDomain($exposed, 'expose.fr'), 'critical');

        // An organization the user does not belong to must never appear.
        $this->org(User::factory()->create(), 'Client Étranger');

        $html = $this->actingAs($owner)->withSession($this->in($exposed))
            ->get(route('console'))->assertOk()
            ->assertSee('Client Exposé')->assertSee('Client Sain')
            ->assertSee('1 critiques')->assertDontSee('Client Étranger')
            ->getContent();

        // Worst-first: the exposed client is listed before the clean one.
        $this->assertLessThan(strpos($html, 'Client Sain'), strpos($html, 'Client Exposé'));
    }

    public function test_console_link_shows_only_when_the_user_has_several_organizations(): void
    {
        $user = User::factory()->create();
        $soloOrg = $this->org($user, 'Seule');

        $this->actingAs($user)->withSession($this->in($soloOrg))
            ->get(route('dashboard'))->assertDontSee(route('console'));

        $this->org($user, 'Deuxième');
        $this->actingAs($user)->withSession($this->in($soloOrg))
            ->get(route('dashboard'))->assertSee(route('console'));
    }

    public function test_org_mandate_and_removal_requests_are_separate_from_personal(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner, 'Exemple SAS');
        $org->update(['billing_email' => 'dpo@exemple.fr']);
        $broker = DataBroker::create(['name' => 'Spokeo Test', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'removal_method' => 'email', 'dpo_email' => 'dpo@spokeo.test']);
        $s = $this->in($org);

        // Sign the organization mandate.
        $this->actingAs($owner)->withSession($s)->post(route('removal.mandate.sign'), ['accept' => '1'])->assertRedirect(route('removal.index'));
        $this->assertTrue($org->fresh()->hasActiveMandate());
        $this->assertFalse($owner->fresh()->hasActiveMandate()); // personal space is untouched

        // Create an org request; it is owned by the organization, not the signer.
        $this->actingAs($owner)->withSession($s)->post(route('removal.store'), ['data_broker_id' => $broker->id, 'type' => 'erasure'])->assertRedirect();
        $removal = $org->removalRequests()->firstOrFail();
        $this->assertNull($removal->user_id);
        $this->assertSame($org->id, $removal->organization_id);
        $this->assertSame(0, $owner->removalRequests()->count());

        // The org letter names the organization; the request shows in the org tracker.
        $this->actingAs($owner)->withSession($s)->get(route('removal.letter', $removal))->assertOk();
        $this->actingAs($owner)->withSession($s)->get(route('removal.index'))->assertOk()->assertSee('Spokeo Test');
    }

    public function test_org_removals_need_owner_or_admin_and_block_the_identity_scanner(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);
        $analyst = $this->member($org, OrgRole::Analyst);
        $s = $this->in($org);

        $this->actingAs($analyst)->withSession($s)->get(route('removal.index'))->assertForbidden();
        $this->actingAs($owner)->withSession($s)->get(route('removal.index'))->assertOk();

        // The people-search scanner is identity-based: not available inside an organization.
        $this->actingAs($owner)->withSession($s)->post(route('removal.brokers.scan'))->assertNotFound();
    }

    public function test_report_branding_is_saved_and_embedded_in_the_pdf(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $org = $this->org($owner, 'MSP Client');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $logo = UploadedFile::fake()->createWithContent('logo.png', $png);

        $this->actingAs($owner)->withSession($this->in($org))->put(route('org.update'), [
            'name' => 'MSP Client', 'digest_frequency' => 'weekly',
            'brand_color' => '#1E90FF', 'logo' => $logo,
        ])->assertRedirect();

        $org->refresh();
        $this->assertSame('#1E90FF', $org->brand_color);
        $this->assertNotNull($org->brand_logo_path);
        Storage::disk('local')->assertExists($org->brand_logo_path);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $org->brandLogoDataUri());

        // The report renders (and embeds the raster logo) without error.
        $pdf = app(ReportBuilder::class)->executive($org);
        $this->assertStringStartsWith('%PDF', $pdf);

        // Removing the logo deletes the stored file.
        $this->actingAs($owner)->withSession($this->in($org))->put(route('org.update'), [
            'name' => 'MSP Client', 'digest_frequency' => 'weekly', 'remove_logo' => '1',
        ])->assertRedirect();
        $this->assertNull($org->fresh()->brand_logo_path);
    }

    public function test_msp_exports_findings_as_csv_and_json_with_masked_values_only(): void
    {
        [$owner, $org] = $this->orgWithFindings();
        $s = $this->in($org);
        $masked = $org->findings()->with('asset')->first()->asset->display_value;
        $this->assertNotSame('compta@exemple.fr', $masked); // sanity: the display value really is masked

        $csv = $this->actingAs($owner)->withSession($s)->get(route('org.reports.export', 'csv'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString('element;type;titre', $body);
        $this->assertStringContainsString($masked, $body);
        $this->assertStringNotContainsString('compta@exemple.fr', $body); // raw value never leaves

        $json = $this->actingAs($owner)->withSession($s)->get(route('org.reports.export', 'json'));
        $json->assertOk();
        $data = json_decode($json->streamedContent(), true);
        $this->assertSame($org->name, $data['organization']);
        $this->assertNotEmpty($data['findings']);
        $this->assertStringNotContainsString('compta@exemple.fr', $json->streamedContent());

        // Export is organization-only; a bad format and the personal workspace both 404.
        $this->actingAs($owner)->withSession($s)->get('/rapports/resultats.xml')->assertNotFound();
        $this->flushSession(); // drop the org workspace → personal space
        $this->actingAs($owner)->get(route('org.reports.export', 'csv'))->assertNotFound();
    }

    public function test_csv_export_neutralises_spreadsheet_formula_injection(): void
    {
        [$owner, $org] = $this->orgWithFindings();
        $evil = User::factory()->create(['name' => '=HYPERLINK("http://evil")']);
        $org->members()->attach($evil->id, ['role' => OrgRole::Analyst->value]);
        $org->findings()->first()->forceFill(['assignee_id' => $evil->id])->save();

        $body = $this->actingAs($owner)->withSession($this->in($org))
            ->get(route('org.reports.export', 'csv'))->streamedContent();

        $this->assertStringContainsString('\'=HYPERLINK', $body); // quoted, so Excel treats it as text
        $this->assertStringNotContainsString(';=HYPERLINK', $body); // never a bare formula cell
    }

    public function test_assigning_a_finding_emails_the_new_assignee_but_not_on_self_assignment(): void
    {
        Notification::fake();
        [$owner, $org] = $this->orgWithFindings();
        $analyst = $this->member($org, OrgRole::Analyst);
        $finding = $org->findings()->first();
        $s = $this->in($org);

        $this->actingAs($owner)->withSession($s)->post(route('findings.assign', $finding), ['assignee_id' => $analyst->id])->assertRedirect();
        Notification::assertSentTo($analyst, FindingAssigned::class);

        // Re-saving the same assignee sends nothing new.
        Notification::fake();
        $this->actingAs($owner)->withSession($s)->post(route('findings.assign', $finding), ['assignee_id' => $analyst->id])->assertRedirect();
        Notification::assertNothingSent();

        // Assigning a finding to yourself never emails you.
        $this->actingAs($owner)->withSession($s)->post(route('findings.assign', $finding), ['assignee_id' => $owner->id])->assertRedirect();
        Notification::assertNotSentTo($owner, FindingAssigned::class);
    }

    public function test_overdue_assigned_findings_remind_the_assignee_once_per_due_date(): void
    {
        Notification::fake();
        [$owner, $org] = $this->orgWithFindings();
        $analyst = $this->member($org, OrgRole::Analyst);
        $finding = $org->findings()->first();
        $finding->forceFill(['assignee_id' => $analyst->id, 'due_on' => today()->subDay(), 'due_reminded_at' => null])->save();

        $this->artisan('findings:overdue')->assertSuccessful();
        Notification::assertSentTo($analyst, FindingDueReminder::class, fn (FindingDueReminder $n) => $n->overdue === true);
        $this->assertNotNull($finding->fresh()->due_reminded_at);

        // A second run does not nudge again for the same due date.
        Notification::fake();
        $this->artisan('findings:overdue')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_brand_color_must_be_a_valid_hex(): void
    {
        $owner = User::factory()->create();
        $org = $this->org($owner);

        $this->actingAs($owner)->withSession($this->in($org))->put(route('org.update'), [
            'name' => $org->name, 'digest_frequency' => 'weekly', 'brand_color' => 'blue',
        ])->assertSessionHasErrors('brand_color');
    }
}
