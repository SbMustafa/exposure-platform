<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Jobs\ScanAsset;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $overrides = [])
    {
        return $this->post('/register', [
            'name' => 'Alice',
            'email' => 'Alice@Example.fr',
            'password' => 'correct horse battery staple',
            'password_confirmation' => 'correct horse battery staple',
            'terms' => '1',
            ...$overrides,
        ]);
    }

    public function test_short_passwords_are_refused(): void
    {
        $this->register(['password' => 'Short1!', 'password_confirmation' => 'Short1!'])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_leaked_passwords_are_refused(): void
    {
        $this->leakedPasswords = ['correct horse battery staple'];

        $this->register()->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_terms_must_be_accepted(): void
    {
        $this->register(['terms' => null])->assertSessionHasErrors('terms');
    }

    public function test_sign_up_requires_email_confirmation_before_any_scan(): void
    {
        Notification::fake();
        Queue::fake();

        $this->register()->assertRedirect();

        $user = User::firstOrFail();
        $this->assertSame('alice@example.fr', $user->email);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertSame(0, $user->assets()->count());
        Notification::assertSentTo($user, VerifyEmail::class);
        Queue::assertNothingPushed();

        $this->get('/tableau-de-bord')->assertRedirect('/email/verify');
    }

    public function test_confirming_the_email_creates_the_first_verified_asset_and_scans_it(): void
    {
        Queue::fake();
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect();

        $asset = $user->assets()->sole();
        $this->assertSame(AssetStatus::Verified, $asset->status);
        $this->assertSame($user->email, $asset->value);
        Queue::assertPushed(ScanAsset::class);
    }
}
