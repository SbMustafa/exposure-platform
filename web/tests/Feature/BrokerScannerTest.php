<?php

namespace Tests\Feature;

use App\Jobs\ProcessBrokerResult;
use App\Models\BrokerListing;
use App\Models\DataBroker;
use App\Models\User;
use App\Services\Broker\BrokerScanLauncher;
use App\Services\Domain\ScannerQueue;
use Database\Seeders\DataBrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BrokerFakeQueue extends ScannerQueue
{
    public array $brokerJobs = [];

    public function pushBroker(string $id, array $identity, array $targets): void
    {
        $this->brokerJobs[] = compact('id', 'identity', 'targets');
    }
}

class BrokerScannerTest extends TestCase
{
    use RefreshDatabase;

    private BrokerFakeQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = new BrokerFakeQueue;
        $this->app->instance(ScannerQueue::class, $this->queue);
    }

    public function test_launching_pushes_identity_and_searchable_targets(): void
    {
        (new DataBrokerSeeder)->run();
        $user = User::factory()->create(['identity_profile' => ['first_name' => 'Jean', 'last_name' => 'Martin', 'city' => 'Lyon']]);

        $ulid = app(BrokerScanLauncher::class)->start($user);

        $this->assertNotNull($ulid);
        $this->assertCount(1, $this->queue->brokerJobs);
        $job = $this->queue->brokerJobs[0];
        $this->assertSame("broker:{$ulid}", $job['id']);
        $this->assertSame('Jean Martin', $job['identity']['name']);
        // Only searchable brokers that have a search URL pattern are targeted.
        $this->assertNotEmpty($job['targets']);
        foreach ($job['targets'] as $t) {
            $this->assertArrayHasKey('search_url_pattern', $t);
        }
        $this->assertSame($user->id, Cache::get("broker-scan:{$ulid}"));
    }

    public function test_launching_needs_a_name(): void
    {
        $user = User::factory()->create(['identity_profile' => []]);
        $this->assertNull(app(BrokerScanLauncher::class)->start($user));
        $this->assertCount(0, $this->queue->brokerJobs);
    }

    public function test_results_become_listings_and_keep_user_decisions(): void
    {
        $user = User::factory()->create();
        $broker = DataBroker::create(['name' => 'Spokeo Test', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'removal_method' => 'web_form']);
        Cache::put('broker-scan:KEY1', $user->id, now()->addMinutes(20));

        $payload = ['results' => ['broker' => ['listings' => [
            ['broker_id' => $broker->id, 'confidence' => 'high', 'matched' => true, 'url' => 'https://x.test/jean'],
        ]]]];
        (new ProcessBrokerResult('KEY1', $payload))->handle();

        $listing = BrokerListing::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('high', $listing->confidence);
        $this->assertTrue($listing->matched);
        $this->assertSame('candidate', $listing->status);

        // The user confirms; a re-scan must not reset their decision.
        $listing->update(['status' => 'confirmed']);
        Cache::put('broker-scan:KEY2', $user->id, now()->addMinutes(20));
        (new ProcessBrokerResult('KEY2', $payload))->handle();
        $this->assertSame('confirmed', $listing->fresh()->status);
        $this->assertSame(1, BrokerListing::where('user_id', $user->id)->count());
    }

    public function test_scan_route_and_listing_confirmation(): void
    {
        (new DataBrokerSeeder)->run();
        $user = User::factory()->create(['identity_profile' => ['first_name' => 'Jean', 'last_name' => 'Martin']]);
        $broker = DataBroker::where('name', 'Spokeo')->firstOrFail();
        $listing = BrokerListing::create(['user_id' => $user->id, 'data_broker_id' => $broker->id, 'confidence' => 'medium', 'status' => 'candidate']);

        $this->actingAs($user)->post(route('removal.brokers.scan'))->assertRedirect();
        $this->assertCount(1, $this->queue->brokerJobs);

        $this->actingAs($user)->post(route('removal.brokers.confirm', $listing))->assertRedirect();
        $this->assertSame('confirmed', $listing->fresh()->status);

        $this->actingAs($user)->post(route('removal.brokers.confirm', $listing), ['dismiss' => '1'])->assertRedirect();
        $this->assertSame('dismissed', $listing->fresh()->status);

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('removal.brokers.confirm', $listing))->assertNotFound();
    }

    public function test_monthly_rescan_launches_only_for_due_identities(): void
    {
        (new DataBrokerSeeder)->run();
        $due = User::factory()->create(['email_verified_at' => now(), 'identity_profile' => ['first_name' => 'Anne', 'last_name' => 'Durand']]);
        $recent = User::factory()->create(['email_verified_at' => now(), 'identity_profile' => ['first_name' => 'Luc', 'last_name' => 'Petit']]);
        $recent->forceFill(['last_broker_scan_at' => now()->subDays(3)])->saveQuietly();
        User::factory()->create(['email_verified_at' => now(), 'identity_profile' => []]); // no name

        $this->artisan('brokers:rescan')->assertOk();

        $this->assertCount(1, $this->queue->brokerJobs);
        $this->assertSame('Anne Durand', $this->queue->brokerJobs[0]['identity']['name']);
        $this->assertNotNull($due->fresh()->last_broker_scan_at);
    }

    public function test_reappearance_opens_a_new_request_with_a_mandate(): void
    {
        $user = User::factory()->create();
        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);
        $broker = DataBroker::create(['name' => 'Spokeo Test', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'removal_method' => 'email', 'dpo_email' => 'dpo@spokeo.test']);
        // A previously completed removal for this broker.
        $user->removalRequests()->create(['data_broker_id' => $broker->id, 'target_name' => $broker->name, 'type' => 'erasure', 'method' => 'email', 'legal_basis' => 'gdpr_art_17', 'status' => 'completed']);

        Cache::put('broker-scan:RE1', $user->id, now()->addMinutes(20));
        $payload = ['results' => ['broker' => ['listings' => [['broker_id' => $broker->id, 'confidence' => 'high', 'matched' => true, 'url' => 'https://x.test/anne']]]]];
        (new ProcessBrokerResult('RE1', $payload))->handle();

        $open = $user->removalRequests()->where('data_broker_id', $broker->id)->open()->get();
        $this->assertCount(1, $open);
        $this->assertSame('reappeared', $open->first()->events()->first()->type);

        // Running again while one is open must not stack a second request.
        Cache::put('broker-scan:RE2', $user->id, now()->addMinutes(20));
        (new ProcessBrokerResult('RE2', $payload))->handle();
        $this->assertSame(1, $user->removalRequests()->where('data_broker_id', $broker->id)->open()->count());
    }

    public function test_no_auto_request_without_a_mandate(): void
    {
        $user = User::factory()->create(); // no mandate
        $broker = DataBroker::create(['name' => 'Spokeo Test', 'country' => 'US', 'category' => 'people_search', 'searchable' => true, 'removal_method' => 'email']);
        $user->removalRequests()->create(['data_broker_id' => $broker->id, 'target_name' => $broker->name, 'type' => 'erasure', 'method' => 'email', 'legal_basis' => 'gdpr_art_17', 'status' => 'completed']);

        Cache::put('broker-scan:NM1', $user->id, now()->addMinutes(20));
        (new ProcessBrokerResult('NM1', ['results' => ['broker' => ['listings' => [['broker_id' => $broker->id, 'confidence' => 'high', 'matched' => true]]]]]))->handle();

        $this->assertSame(0, $user->removalRequests()->open()->count());
    }
}
