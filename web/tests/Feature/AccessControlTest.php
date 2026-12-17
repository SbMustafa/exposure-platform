<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\User;
use App\Services\ScanLauncher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_cannot_see_or_touch_each_others_data(): void
    {
        $alice = User::factory()->create();
        $mallory = User::factory()->create();
        $asset = $alice->assets()->create([...Asset::emailAttributes('alice@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($asset, 'manual');
        $finding = $alice->findings()->first();

        $this->actingAs($mallory)->get(route('findings.show', $finding))->assertNotFound();
        $this->actingAs($mallory)->post(route('findings.steps', $finding), ['step' => 'mfa'])->assertNotFound();
        $this->actingAs($mallory)->post(route('findings.status', $finding), ['status' => 'false_positive', 'reason' => 'pas moi'])->assertNotFound();
        $this->actingAs($mallory)->post(route('assets.scan', $asset))->assertNotFound();
        $this->actingAs($mallory)->delete(route('assets.destroy', $asset))->assertNotFound();
        $this->actingAs($mallory)->get(route('findings.index'))->assertOk()->assertDontSee($finding->title);

        $this->assertDatabaseHas('assets', ['id' => $asset->id]);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect('/login');
        $this->get(route('findings.index'))->assertRedirect('/login');
    }

    public function test_an_email_is_analysed_on_attestation_without_a_confirmation_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('assets.store'), ['email' => 'second@example.fr'])->assertSessionHasErrors('attest');
        $this->assertSame(0, $user->assets()->count());

        $this->actingAs($user)->post(route('assets.store'), ['email' => 'second@example.fr', 'attest' => '1'])->assertRedirect();
        $asset = $user->assets()->sole();
        $this->assertSame(AssetStatus::Verified, $asset->status);
        $this->assertSame('attestation', $asset->verification_method);
        $this->assertSame(1, $asset->scans()->count());
        Notification::assertNothingSentTo($user);
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'type' => 'asset_attested']);
    }

    public function test_a_pending_email_can_be_analysed_on_attestation_and_only_by_its_owner(): void
    {
        $alice = User::factory()->create();
        $mallory = User::factory()->create();
        $asset = $alice->assets()->create([...Asset::emailAttributes('vieux@example.fr'), 'status' => AssetStatus::Pending]);

        $this->actingAs($mallory)->post(route('assets.attest', $asset), ['attest' => '1'])->assertNotFound();
        $this->actingAs($alice)->post(route('assets.attest', $asset), ['attest' => '1'])->assertRedirect();
        $this->assertSame(AssetStatus::Verified, $asset->fresh()->status);
        $this->assertSame(1, $asset->scans()->count());
    }

    public function test_the_proof_link_only_works_for_the_owner_and_when_signed(): void
    {
        $alice = User::factory()->create();
        $mallory = User::factory()->create();
        $asset = $alice->assets()->create([...Asset::emailAttributes('second@example.fr'), 'status' => AssetStatus::Pending]);
        $url = URL::temporarySignedRoute('assets.verify', now()->addDay(), ['asset' => $asset->id, 'h' => substr($asset->value_hash, 0, 16)]);

        $this->actingAs($mallory)->get($url)->assertNotFound();
        $this->actingAs($alice)->get($url.'x')->assertForbidden();
        $this->assertSame(AssetStatus::Pending, $asset->fresh()->status);

        $this->actingAs($alice)->get($url)->assertRedirect(route('dashboard'));
        $this->assertSame(AssetStatus::Verified, $asset->fresh()->status);
    }

    public function test_responses_carry_a_strict_content_security_policy(): void
    {
        $csp = $this->get('/')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_the_email_detail_page_and_navigation_render(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $clean = $user->assets()->create([...Asset::emailAttributes('clean@example.fr'), 'status' => AssetStatus::Verified]);
        $leaky = $user->assets()->create([...Asset::emailAttributes('fuite@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($leaky, 'manual');
        app(ScanLauncher::class)->start($clean, 'manual');

        $this->actingAs($user)->get(route('assets.show', $clean))->assertOk()->assertSee('Aucune fuite connue');
        $this->actingAs($user)->get(route('assets.show', $leaky))->assertOk()->assertSee('Fuites de données');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('Logiciels espions')->assertSee('Tout analyser');
        $this->actingAs($user)->get(route('findings.index', ['module' => 'breach']))->assertOk();
        $this->actingAs($user)->getJson(route('scans.status'))->assertOk()->assertJsonStructure(['scanning', 'open']);
        $this->actingAs($user)->post(route('scans.all'))->assertRedirect();
    }
}
