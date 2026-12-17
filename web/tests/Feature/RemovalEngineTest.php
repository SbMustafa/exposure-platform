<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\BrokerCategory;
use App\Enums\RemovalMethod;
use App\Enums\RemovalStatus;
use App\Enums\RemovalType;
use App\Models\Asset;
use App\Models\DataBroker;
use App\Models\RemovalRequest;
use App\Models\User;
use App\Notifications\RemovalReminder;
use App\Services\Removal\RemovalLifecycle;
use Database\Seeders\DataBrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RemovalEngineTest extends TestCase
{
    use RefreshDatabase;

    private function broker(): DataBroker
    {
        return DataBroker::create([
            'name' => 'Example Data SAS', 'country' => 'FR', 'category' => 'people_search',
            'searchable' => true, 'removal_method' => 'email', 'dpo_email' => 'dpo@example.test',
            'info_required' => ['name', 'email'],
        ]);
    }

    private function request(User $user, DataBroker $broker): RemovalRequest
    {
        return $user->removalRequests()->create([
            'data_broker_id' => $broker->id, 'target_name' => $broker->name,
            'type' => RemovalType::Erasure, 'method' => RemovalMethod::Email,
            'legal_basis' => RemovalType::Erasure->legalBasis(), 'status' => RemovalStatus::Draft,
        ]);
    }

    public function test_the_catalog_seeds_and_casts_correctly(): void
    {
        (new DataBrokerSeeder)->run();

        $this->assertGreaterThanOrEqual(8, DataBroker::count());
        $broker = DataBroker::where('name', 'Spokeo')->firstOrFail();
        $this->assertInstanceOf(BrokerCategory::class, $broker->category);
        $this->assertSame(BrokerCategory::PeopleSearch, $broker->category);
        $this->assertSame(RemovalMethod::WebForm, $broker->removal_method);
        $this->assertSame(['name', 'email'], $broker->info_required);
        $this->assertNull($broker->last_checked_at); // staff must verify before first use
    }

    public function test_mandate_signing_and_revocation(): void
    {
        $user = User::factory()->create();
        $this->assertFalse($user->hasActiveMandate());

        $mandate = $user->mandates()->create([
            'version' => '2026-12', 'scope' => 'Envoi de demandes RGPD aux courtiers de mes données.',
            'signed_at' => now(), 'signature_ip' => '203.0.113.5',
        ]);
        $this->assertTrue($user->hasActiveMandate());
        $this->assertTrue($user->activeMandate()->is($mandate));

        $mandate->update(['revoked_at' => now()]);
        $this->assertFalse($user->fresh()->hasActiveMandate());
    }

    public function test_request_owner_and_event_timeline(): void
    {
        $user = User::factory()->create();
        $request = $this->request($user, $this->broker());

        $this->assertTrue($request->owner()->is($user));

        $request->record('created', 'first');
        $request->record('note', 'second');
        $this->assertSame(['created', 'note'], $request->events()->pluck('type')->all());
    }

    public function test_lifecycle_sets_gdpr_deadlines_and_next_actions(): void
    {
        $user = User::factory()->create();
        $lifecycle = new RemovalLifecycle;

        $request = $lifecycle->markSent($this->request($user, $this->broker()));
        $this->assertSame(RemovalStatus::Sent, $request->status);
        $this->assertTrue($request->deadline_at->isSameDay(now()->addMonth()));
        $this->assertTrue($request->next_action_at->isSameDay(now()->addDays(30)));
        $this->assertSame('sent', $request->events()->first()->type);

        $lifecycle->markAcknowledged($request, extended: true);
        $this->assertSame(RemovalStatus::Acknowledged, $request->status);
        $this->assertTrue($request->deadline_at->isSameDay(now()->addMonths(3)));

        $lifecycle->markCompleted($request, confirmedByRescan: true);
        $this->assertSame(RemovalStatus::Completed, $request->status);
        $this->assertTrue($request->confirmed_by_rescan);
        $this->assertNull($request->next_action_at);
        $this->assertFalse($request->status->isOpen());
    }

    public function test_reminder_escalates_to_cnil_after_the_deadline(): void
    {
        $user = User::factory()->create();
        $broker = $this->broker();
        $lifecycle = new RemovalLifecycle;

        // Past the legal deadline with no answer → CNIL complaint.
        $overdue = $this->request($user, $broker);
        $overdue->forceFill(['status' => RemovalStatus::Sent, 'sent_at' => now()->subMonths(2), 'deadline_at' => now()->subMonth()])->save();
        $lifecycle->remind($overdue);
        $this->assertSame(RemovalStatus::NoAnswer, $overdue->status);
        $this->assertSame('cnil_complaint', $overdue->next_action);

        // Still within the deadline → just a follow-up reminder.
        $pending = $lifecycle->markSent($this->request($user, $broker));
        $lifecycle->remind($pending);
        $this->assertSame('reminder', $pending->next_action);
        $this->assertTrue($pending->next_action_at->isSameDay(now()->addDays(15)));
    }

    public function test_due_for_action_scope_finds_overdue_open_requests(): void
    {
        $user = User::factory()->create();
        $broker = $this->broker();
        $due = $this->request($user, $broker);
        $due->forceFill(['status' => RemovalStatus::Sent, 'next_action_at' => now()->subDay()])->save();
        $future = $this->request($user, $broker);
        $future->forceFill(['status' => RemovalStatus::Sent, 'next_action_at' => now()->addWeek()])->save();

        $ids = RemovalRequest::dueForAction()->pluck('id')->all();
        $this->assertContains($due->id, $ids);
        $this->assertNotContains($future->id, $ids);
    }

    public function test_mandate_sign_and_revoke_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('removal.mandate.sign'), ['accept' => '1'])
            ->assertRedirect(route('removal.index'));
        $this->assertTrue($user->fresh()->hasActiveMandate());

        $this->actingAs($user)->delete(route('removal.mandate.revoke'))->assertRedirect();
        $this->assertFalse($user->fresh()->hasActiveMandate());
    }

    public function test_a_request_cannot_be_created_without_a_mandate(): void
    {
        $user = User::factory()->create();
        $broker = $this->broker();

        $this->actingAs($user)->post(route('removal.store'), ['data_broker_id' => $broker->id, 'type' => 'erasure'])
            ->assertForbidden();
        $this->assertSame(0, $user->removalRequests()->count());
    }

    public function test_create_a_request_from_a_broker_and_download_its_letter(): void
    {
        $user = User::factory()->create(['identity_profile' => ['first_name' => 'Jean', 'last_name' => 'Martin', 'city' => 'Lyon']]);
        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);
        $broker = $this->broker();

        $this->actingAs($user)->post(route('removal.store'), ['data_broker_id' => $broker->id, 'type' => 'erasure'])
            ->assertRedirect();

        $removal = $user->removalRequests()->firstOrFail();
        $this->assertSame('Example Data SAS', $removal->target_name);
        $this->assertSame(RemovalType::Erasure, $removal->type);
        $this->assertSame('created', $removal->events()->firstOrFail()->type);

        $pdf = $this->actingAs($user)->get(route('removal.letter', $removal))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_one_click_from_a_footprint_finding(): void
    {
        $user = User::factory()->create();
        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);
        $asset = $user->assets()->create([...Asset::usernameAttributes('jmartin'), 'status' => AssetStatus::Verified]);
        $finding = $user->findings()->create([
            'asset_id' => $asset->id, 'module' => 'footprint', 'type' => 'account',
            'fingerprint' => 'fp-acct', 'title' => 'Compte GitHub', 'summary' => 's', 'severity' => 'low',
            'source' => 'footprint', 'status' => 'new', 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);

        $this->actingAs($user)->post(route('removal.store'), ['finding_id' => $finding->id, 'type' => 'erasure'])
            ->assertRedirect();

        $removal = $user->removalRequests()->firstOrFail();
        $this->assertSame($finding->id, $removal->finding_id);
        $this->assertSame($asset->id, $removal->asset_id);
    }

    public function test_another_users_request_is_not_reachable(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $removal = $this->request($owner, $this->broker());

        $this->actingAs($other)->get(route('removal.show', $removal))->assertNotFound();
        $this->actingAs($other)->get(route('removal.letter', $removal))->assertNotFound();
        $this->actingAs($other)->post(route('removal.transition', $removal), ['action' => 'sent'])->assertNotFound();
    }

    public function test_transition_marks_a_request_sent(): void
    {
        $user = User::factory()->create();
        $removal = $this->request($user, $this->broker());

        $this->actingAs($user)->post(route('removal.transition', $removal), ['action' => 'sent'])->assertRedirect();
        $this->assertSame(RemovalStatus::Sent, $removal->fresh()->status);
    }

    public function test_tracker_and_detail_pages_render(): void
    {
        (new DataBrokerSeeder)->run();
        $user = User::factory()->create();
        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);
        $removal = $this->request($user, DataBroker::where('name', 'Spokeo')->firstOrFail());

        $this->actingAs($user)->get(route('removal.mandate'))->assertOk()->assertSee('Mandat');
        $this->actingAs($user)->get(route('removal.index'))->assertOk()->assertSee('Spokeo')->assertSee($removal->target_name);
        $this->actingAs($user)->get(route('removal.show', $removal))->assertOk()->assertSee('Historique');
    }

    public function test_follow_up_reminds_within_the_deadline(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $req = $this->request($user, $this->broker());
        $req->forceFill(['status' => RemovalStatus::Sent, 'sent_at' => now(), 'deadline_at' => now()->addMonth(), 'next_action' => 'reminder', 'next_action_at' => now()->subDay()])->save();

        $this->artisan('removal:follow-up')->assertOk();

        $this->assertSame(RemovalStatus::Sent, $req->fresh()->status);
        $this->assertTrue($req->fresh()->next_action_at->isSameDay(now()->addDays(15)));
        Notification::assertSentTo($user, RemovalReminder::class, fn (RemovalReminder $n) => $n->deadlineMissed === false);
    }

    public function test_follow_up_escalates_overdue_to_cnil(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $req = $this->request($user, $this->broker());
        $req->forceFill(['status' => RemovalStatus::Sent, 'sent_at' => now()->subMonths(2), 'deadline_at' => now()->subMonth(), 'next_action' => 'await_deadline', 'next_action_at' => now()->subDay()])->save();

        $this->artisan('removal:follow-up')->assertOk();

        $fresh = $req->fresh();
        $this->assertSame(RemovalStatus::NoAnswer, $fresh->status);
        $this->assertSame('cnil_complaint', $fresh->next_action);
        $this->assertNull($fresh->next_action_at); // drops out of the queue, no daily re-fire
        Notification::assertSentTo($user, RemovalReminder::class, fn (RemovalReminder $n) => $n->deadlineMissed === true);

        // Run again: already escalated, so it is not picked up a second time.
        Notification::fake();
        $this->artisan('removal:follow-up')->assertOk();
        Notification::assertNothingSent();
    }

    public function test_google_delisting_request_and_letter(): void
    {
        $user = User::factory()->create(['identity_profile' => ['first_name' => 'Jean', 'last_name' => 'Martin']]);
        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);

        $this->actingAs($user)->post(route('removal.google'), ['url' => 'https://exemple.com/jean', 'kind' => 'rtbf'])
            ->assertRedirect();

        $removal = $user->removalRequests()->firstOrFail();
        $this->assertSame(RemovalType::Delisting, $removal->type);
        $this->assertSame('Google', $removal->target_name);
        $this->assertSame('https://exemple.com/jean', $removal->target_url);
        $this->assertSame('rtbf', $removal->events()->firstOrFail()->note);

        // Detail page shows the Google form link; the letter PDF carries the URL.
        $this->actingAs($user)->get(route('removal.show', $removal))->assertOk()
            ->assertSee('reportcontent.google.com/forms/rtbf')->assertSee('exemple.com/jean');
        $pdf = $this->actingAs($user)->get(route('removal.letter', $removal))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_google_delisting_needs_a_mandate_and_a_valid_url(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('removal.google'), ['url' => 'https://x.test/p', 'kind' => 'rtbf'])->assertForbidden();

        $user->mandates()->create(['version' => '2026-12', 'scope' => 's', 'signed_at' => now()]);
        $this->actingAs($user)->post(route('removal.google'), ['url' => 'not-a-url', 'kind' => 'rtbf'])->assertSessionHasErrors('url');
        $this->assertSame(0, $user->removalRequests()->count());
    }

    public function test_cnil_complaint_pdf_available_only_after_escalation(): void
    {
        $user = User::factory()->create(['identity_profile' => ['first_name' => 'Jean', 'last_name' => 'Martin', 'city' => 'Lyon']]);
        $broker = $this->broker();

        $draft = $this->request($user, $broker);
        $this->actingAs($user)->get(route('removal.complaint', $draft))->assertNotFound();

        $overdue = $this->request($user, $broker);
        $overdue->forceFill(['status' => RemovalStatus::NoAnswer, 'next_action' => 'cnil_complaint', 'sent_at' => now()->subMonths(2), 'deadline_at' => now()->subMonth()])->save();
        $pdf = $this->actingAs($user)->get(route('removal.complaint', $overdue))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('removal.complaint', $overdue))->assertNotFound();
    }
}
