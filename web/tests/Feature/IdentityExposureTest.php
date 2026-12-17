<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Models\Asset;
use App\Models\Organization;
use App\Models\User;
use App\Services\ScanLauncher;
use App\Support\PhoneNumber;
use App\Support\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityExposureTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_normalisation(): void
    {
        $this->assertSame('+33612345678', PhoneNumber::normalize('06 12 34 56 78'));
        $this->assertSame('+33612345678', PhoneNumber::normalize('+33 6 12 34 56 78'));
        $this->assertNull(PhoneNumber::normalize('123'));
        $this->assertStringContainsString('•', PhoneNumber::mask('+33612345678'));
    }

    public function test_a_phone_is_added_on_attestation_and_scanned(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);

        $this->actingAs($user)->post(route('assets.phones.store'), ['phone' => '0612345678'])->assertSessionHasErrors('attest');
        $this->actingAs($user)->post(route('assets.phones.store'), ['phone' => '0612345678', 'attest' => '1'])->assertRedirect();

        $asset = $user->assets()->sole();
        $this->assertSame(AssetType::Phone, $asset->type);
        $this->assertSame('+33612345678', $asset->value);
        $this->assertSame(1, $asset->scans()->count());
    }

    public function test_the_identity_profile_is_saved_and_shown_on_the_exposure_sheet(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->put(route('settings.preferences.update'), [
            'name' => 'Compte', 'locale' => 'fr', 'timezone' => 'Europe/Paris', 'digest_frequency' => 'daily',
            'id_first_name' => 'Mostafa', 'id_last_name' => 'Sbahi', 'id_birth_year' => '1998', 'id_city' => 'Paris',
        ])->assertRedirect();

        $this->assertSame('Mostafa', $user->fresh()->identity()['first_name']);
        $this->assertSame(1998, $user->fresh()->identity()['birth_year']);

        $this->actingAs($user)->get(route('exposure.show'))->assertOk()->assertSee('Mostafa Sbahi')->assertSee('Paris');
    }

    public function test_the_exposure_sheet_aggregates_leaked_data_types_across_identifiers(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $email = $user->assets()->create([...Asset::emailAttributes('moi@example.fr'), 'status' => AssetStatus::Verified]);
        app(ScanLauncher::class)->start($email, 'manual');

        $this->actingAs($user)->get(route('exposure.show'))->assertOk()->assertSee('Vos données qui circulent');
    }

    public function test_the_exposure_sheet_is_personal_only(): void
    {
        $owner = User::factory()->create();
        $org = Organization::create(['name' => 'X']);
        $org->members()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->withSession([Workspace::SESSION_KEY => $org->id])->get(route('exposure.show'))->assertNotFound();
    }

    public function test_theme_preference_is_saved(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('settings.theme'), ['theme' => 'dark'])->assertOk();
        $this->assertSame('dark', $user->fresh()->theme);
        $this->actingAs($user)->postJson(route('settings.theme'), ['theme' => 'neon'])->assertStatus(422);
    }
}
