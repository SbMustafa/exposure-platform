<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\User;
use App\Services\Password\LeakedPasswordSource;
use App\Support\PasswordMask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeakedPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $user->forceFill(['staff_role' => 'super_admin'])->save();

        return $user;
    }

    private function ownEmailAsset(User $user): Asset
    {
        return $user->assets()->create([...Asset::emailAttributes($user->email), 'status' => AssetStatus::Verified]);
    }

    private function confirmed(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    public function test_masking_keeps_only_the_first_and_last_character(): void
    {
        $this->assertSame('S•••••••••!', PasswordMask::mask('Soleil2019!'));
        $this->assertSame('••', PasswordMask::mask('ab'));
    }

    public function test_a_super_admin_sees_masked_then_clear_passwords_for_their_own_email(): void
    {
        $admin = $this->superAdmin();
        $asset = $this->ownEmailAsset($admin);

        $masked = $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $asset))->assertOk();
        $masked->assertSee('•')->assertSee('Révéler en clair');

        $clear = app(LeakedPasswordSource::class)->forEmail($admin->email)[0]['password'];
        $this->actingAs($admin)->withSession($this->confirmed())->post(route('assets.passwords.reveal', $asset))->assertOk()->assertSee($clear, false);
        $this->assertDatabaseHas('security_events', ['user_id' => $admin->id, 'type' => 'password_revealed']);
    }

    public function test_a_super_admin_cannot_reveal_another_persons_passwords(): void
    {
        $admin = $this->superAdmin();
        $victim = User::factory()->create();
        $victimAsset = $victim->assets()->create([...Asset::emailAttributes('victime@example.fr'), 'status' => AssetStatus::Verified]);
        // Even an address the admin added to their own account, if it is not their account email.
        $otherOwn = $admin->assets()->create([...Asset::emailAttributes('autre@example.fr'), 'status' => AssetStatus::Verified]);

        $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $victimAsset))->assertNotFound();
        $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $otherOwn))->assertForbidden();
        $this->actingAs($admin)->withSession($this->confirmed())->post(route('assets.passwords.reveal', $otherOwn))->assertForbidden();
    }

    public function test_a_regular_user_has_no_access_even_to_their_own_email(): void
    {
        $user = User::factory()->create();
        $asset = $this->ownEmailAsset($user);

        $this->actingAs($user)->withSession($this->confirmed())->get(route('assets.passwords', $asset))->assertNotFound();
        $this->actingAs($user)->withSession($this->confirmed())->post(route('assets.passwords.reveal', $asset))->assertNotFound();
    }

    public function test_password_confirmation_is_required(): void
    {
        $admin = $this->superAdmin();
        $asset = $this->ownEmailAsset($admin);
        $this->actingAs($admin)->get(route('assets.passwords', $asset))->assertRedirect(route('password.confirm'));
    }

    public function test_clean_addresses_return_nothing(): void
    {
        $admin = $this->superAdmin();
        $admin->forceFill(['email' => 'clean-admin@example.fr'])->save();
        $asset = $this->ownEmailAsset($admin);
        $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $asset))->assertOk()->assertSee('Aucun mot de passe');
    }

    public function test_an_address_verified_by_email_link_is_revealable(): void
    {
        $admin = $this->superAdmin();
        $linked = $admin->assets()->create([...Asset::emailAttributes('autre@example.fr'), 'status' => AssetStatus::Verified, 'verification_method' => 'email_link']);

        $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $linked))->assertOk();
    }

    public function test_in_local_development_a_super_admin_can_reveal_any_address_they_added(): void
    {
        $this->app['env'] = 'local';
        $admin = $this->superAdmin();
        $added = $admin->assets()->create([...Asset::emailAttributes('test-perso@example.fr'), 'status' => AssetStatus::Verified]);

        $this->actingAs($admin)->withSession($this->confirmed())->get(route('assets.passwords', $added))->assertOk()->assertSee('Révéler en clair');
    }
}
