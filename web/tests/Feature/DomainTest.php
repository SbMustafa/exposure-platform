<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\FindingStatus;
use App\Enums\ScanStatus;
use App\Enums\Severity;
use App\Models\Asset;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\DomainVerificationLost;
use App\Notifications\NewFindingsAlert;
use App\Services\Domain\DnsResolver;
use App\Services\Domain\DomainScanProcessor;
use App\Services\Domain\FreeDomainTeaser;
use App\Services\Domain\SafeHttp;
use App\Services\Domain\ScannerQueue;
use App\Services\ScanLauncher;
use App\Support\DomainName;
use App\Support\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FakeDns extends DnsResolver
{
    public array $txt = [];

    public array $a = [];

    public function txt(string $name): array
    {
        return $this->txt[$name] ?? [];
    }

    public function ipv4(string $name): array
    {
        return $this->a[$name] ?? [];
    }
}

class FakeScannerQueue extends ScannerQueue
{
    public array $jobs = [];

    public function push(string $id, string $domain, array $checks, bool $verified): void
    {
        $this->jobs[] = compact('id', 'domain', 'checks', 'verified');
    }

    public function pop(int $timeout = 5): ?array
    {
        return null;
    }
}

class DomainTest extends TestCase
{
    use RefreshDatabase;

    private FakeDns $dns;

    private FakeScannerQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns = new FakeDns;
        $this->queue = new FakeScannerQueue;
        $this->app->instance(DnsResolver::class, $this->dns);
        $this->app->instance(ScannerQueue::class, $this->queue);
    }

    private function verifiedDomain(User $user, string $domain = 'exemple.fr'): Asset
    {
        return $user->assets()->create([
            ...Asset::domainAttributes($domain), 'status' => AssetStatus::Verified, 'verification_method' => 'dns',
            'verified_at' => now(), 'last_verification_check_at' => now(),
        ]);
    }

    /** A scanner result shaped like the Python worker's output. */
    private function payload(string $domain, array $results, array $errors = []): array
    {
        return [
            'id' => 'x', 'status' => 'completed', 'domain' => $domain, 'errors' => $errors,
            'checks' => ['email', 'dnssec', 'expiry', 'subdomains', 'services', 'typosquat', 'reputation', 'tls', 'http'],
            'results' => $results,
        ];
    }

    private function badResults(): array
    {
        return [
            'email' => ['mx' => ['mx.exemple.fr'], 'spf' => ['record' => 'v=spf1 mx ~all', 'all' => '~', 'lookups' => 1, 'includes' => []], 'spf_count' => 1,
                'dmarc' => ['record' => 'v=DMARC1; p=none', 'p' => 'none', 'rua' => null], 'dkim_selectors' => ['default'], 'mta_sts' => true],
            'dnssec' => ['signed' => true],
            'subdomains' => ['subdomains' => [
                ['name' => 'old-shop.exemple.fr', 'cname' => 'old-shop.myshopify.com', 'ips' => [], 'status' => 'nxdomain', 'dangling' => true, 'takeover' => true],
                ['name' => 'www.exemple.fr', 'cname' => null, 'ips' => ['203.0.113.10'], 'status' => 'ok'],
            ]],
            'services' => [
                'hosts' => [
                    ['ip' => '203.0.113.10', 'ports' => [443, 3389], 'tags' => [], 'vulns' => ['CVE-2023-1111'], 'hostnames' => []],
                    ['ip' => '104.16.0.1', 'ports' => [3306, 8080], 'tags' => ['cdn'], 'vulns' => [], 'hostnames' => []],
                ],
                'cves' => [['id' => 'CVE-2023-1111', 'kev' => true, 'epss' => 0.9]],
            ],
            'tls' => ['host' => 'exemple.fr', 'valid' => true, 'days_left' => 20, 'not_after' => '2027-01-01T00:00:00+00:00', 'tls1_0' => false, 'tls1_1' => false, 'protocol' => 'TLSv1.3'],
        ];
    }

    public function test_domain_input_is_normalised_and_internal_names_refused(): void
    {
        $this->assertSame('exemple.fr', DomainName::normalize('https://WWW.Exemple.fr/contact?x=1'));
        $this->assertSame('xn--bcher-kva.de', DomainName::normalize('bücher.de'));
        foreach (['localhost', '127.0.0.1', 'intranet.local', 'printer.lan', 'nope', 'a b.fr', 'evil.fr;rm -rf /'] as $bad) {
            $this->assertNull(DomainName::normalize($bad), $bad);
        }
    }

    public function test_a_domain_is_not_scanned_until_the_dns_proof_is_published(): void
    {
        $user = User::factory()->create();
        $org = Organization::create(['name' => 'Exemple SAS']);
        $org->members()->attach($user->id, ['role' => 'owner']);
        // Personal space: domains belong to the Business offer.
        $this->actingAs($user)->post(route('assets.domains.store'), ['domain' => 'exemple.fr'])->assertSessionHasErrors('domain');

        $this->actingAs($user)->withSession([Workspace::SESSION_KEY => $org->id])->post(route('assets.domains.store'), ['domain' => 'https://www.exemple.fr'])->assertRedirect();
        $asset = $org->assets()->sole();
        $this->assertNull($asset->user_id, 'company assets do not belong to a person');
        $this->assertSame('exemple.fr', $asset->value);
        $this->assertSame(AssetStatus::Pending, $asset->status);
        $this->actingAs($user)->get(route('assets.show', $asset))->assertOk()->assertSee('exposure-verification='.$asset->verification_token);

        // Wrong / missing record: refused, nothing queued.
        $this->dns->txt['exemple.fr'] = ['exposure-verification=something-else'];
        $this->actingAs($user)->post(route('assets.domains.verify', $asset), ['method' => 'dns'])->assertSessionHasErrors('verification');
        $this->assertSame([], $this->queue->jobs);

        // Right record: verified, first scan queued with passive + light checks.
        $this->dns->txt['exemple.fr'] = ['v=spf1 -all', 'exposure-verification='.$asset->verification_token];
        $this->actingAs($user)->post(route('assets.domains.verify', $asset), ['method' => 'dns'])->assertRedirect();
        $this->assertSame(AssetStatus::Verified, $asset->fresh()->status);
        $this->assertCount(1, $this->queue->jobs);
        $this->assertTrue($this->queue->jobs[0]['verified']);
        $this->assertContains('tls', $this->queue->jobs[0]['checks']);
    }

    public function test_someone_else_cannot_see_or_verify_my_domain(): void
    {
        $alice = User::factory()->create();
        $mallory = User::factory()->create();
        $asset = $alice->assets()->create([...Asset::domainAttributes('exemple.fr'), 'status' => AssetStatus::Pending]);

        $this->actingAs($mallory)->get(route('assets.show', $asset))->assertNotFound();
        $this->actingAs($mallory)->post(route('assets.domains.verify', $asset), ['method' => 'dns'])->assertNotFound();
    }

    public function test_scanner_results_become_ranked_findings(): void
    {
        $user = User::factory()->create();
        $asset = $this->verifiedDomain($user);
        $scan = app(ScanLauncher::class)->start($asset, 'manual');

        app(DomainScanProcessor::class)->process($scan, $this->payload('exemple.fr', $this->badResults()));

        $this->assertSame(ScanStatus::Completed, $scan->fresh()->status);
        $byType = $user->findings()->get()->groupBy('type');
        $this->assertSame(Severity::Critical, $byType['subdomain_takeover'][0]->severity);
        $this->assertSame(Severity::Critical, $byType['cve'][0]->severity, 'actively exploited CVE');
        $this->assertSame(Severity::High, $byType['risky_port'][0]->severity, 'RDP open');
        $this->assertCount(1, $byType['risky_port'], 'ports of CDN addresses are ignored');
        $this->assertSame(Severity::Medium, $byType['dmarc_none'][0]->severity);
        $this->assertSame(Severity::Low, $byType['cert_expiring'][0]->severity);
        $this->assertSame('v=DMARC1; p=quarantine; rua=mailto:dmarc@exemple.fr', $byType['dmarc_none'][0]->evidence['suggested_record']);
        $this->assertNotNull($user->fresh()->latestScore);
        $this->assertSame(1, $asset->snapshots()->count());

        // Rendered in the user's language from the stored facts.
        app()->setLocale('en');
        $this->assertStringContainsString('Possible takeover', $byType['subdomain_takeover'][0]->localizedTitle());
    }

    public function test_fixes_are_confirmed_by_the_next_scan_but_failed_checks_resolve_nothing(): void
    {
        $user = User::factory()->create();
        $asset = $this->verifiedDomain($user);
        $processor = app(DomainScanProcessor::class);
        $processor->process(app(ScanLauncher::class)->start($asset, 'manual'), $this->payload('exemple.fr', $this->badResults()));

        // DMARC fixed, but the subdomain check failed this time (crt.sh down).
        $results = $this->badResults();
        $results['email']['dmarc'] = ['record' => 'v=DMARC1; p=reject', 'p' => 'reject', 'rua' => null];
        unset($results['subdomains']);
        $processor->process(app(ScanLauncher::class)->start($asset, 'manual'), $this->payload('exemple.fr', $results, ['subdomains' => 'HTTPStatusError']));

        $this->assertSame(FindingStatus::Fixed, $user->findings()->where('type', 'dmarc_none')->sole()->status);
        $this->assertSame(FindingStatus::New, $user->findings()->where('type', 'subdomain_takeover')->sole()->status, 'not resolved by a failed check');
    }

    public function test_a_worsening_certificate_triggers_a_new_alert(): void
    {
        $user = User::factory()->create();
        $asset = $this->verifiedDomain($user);
        $processor = app(DomainScanProcessor::class);
        $processor->process(app(ScanLauncher::class)->start($asset, 'manual'), $this->payload('exemple.fr', $this->badResults()));
        $cert = $user->findings()->where('type', 'cert_expiring')->sole();
        $this->assertNotNull($cert->alerted_at);

        $results = $this->badResults();
        $results['tls']['days_left'] = 5;
        Notification::fake();
        $processor->process(app(ScanLauncher::class)->start($asset, 'scheduled'), $this->payload('exemple.fr', $results));

        $this->assertSame(Severity::High, $cert->fresh()->severity);
        Notification::assertSentTo($user, NewFindingsAlert::class);
    }

    public function test_a_result_for_another_domain_is_rejected(): void
    {
        $user = User::factory()->create();
        $asset = $this->verifiedDomain($user);
        $scan = app(ScanLauncher::class)->start($asset, 'manual');

        app(DomainScanProcessor::class)->process($scan, $this->payload('victim.fr', $this->badResults()));

        $this->assertSame(ScanStatus::Failed, $scan->fresh()->status);
        $this->assertSame(0, $user->findings()->count());
    }

    public function test_scans_stop_when_the_dns_proof_disappears(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $asset = $this->verifiedDomain($user);
        $asset->update(['last_verification_check_at' => now()->subDays(2)]);
        $this->dns->txt['exemple.fr'] = []; // record removed

        $this->assertNull(app(ScanLauncher::class)->start($asset, 'scheduled'));
        $this->assertSame(AssetStatus::Expired, $asset->fresh()->status);
        $this->assertSame([], $this->queue->jobs);
        Notification::assertSentTo($user, DomainVerificationLost::class);
    }

    public function test_the_ownership_file_check_refuses_internal_addresses(): void
    {
        $this->dns->a['intranet-trick.fr'] = ['10.0.0.5'];
        $this->dns->a['metadata-trick.fr'] = ['169.254.169.254'];

        foreach (['intranet-trick.fr', 'metadata-trick.fr'] as $host) {
            try {
                app(SafeHttp::class)->getBody($host, '/.well-known/exposure-verification.txt');
                $this->fail("{$host} should have been refused");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_public_teaser_is_passive_and_shows_counts_only(): void
    {
        $this->post(route('free-scan.domain.store'), ['domain' => 'exemple.fr', 'pow' => $this->solvedPow()])->assertRedirect();
        $job = $this->queue->jobs[0];
        $this->assertFalse($job['verified']);
        $this->assertEmpty(array_intersect(['tls', 'http'], $job['checks']), 'light checks never run on unverified domains');

        $teasers = app(FreeDomainTeaser::class);
        $id = substr($job['id'], 5);
        $this->get(route('free-scan.domain', $id))->assertOk()->assertSee('<meta http-equiv="refresh"', false);

        $teasers->complete($id, $this->payload('exemple.fr', $this->badResults()));
        $page = $this->get(route('free-scan.domain', $id))->assertOk();
        $page->assertDontSee('old-shop.exemple.fr')->assertDontSee('CVE-2023-1111')->assertDontSee('203.0.113.10');
        $this->assertSame(2, $teasers->get($id)['counts']['critical']);
    }
}
