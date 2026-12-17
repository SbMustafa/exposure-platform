<?php

namespace Tests\Feature;

use App\Models\FreeScan;
use App\Models\User;
use App\Notifications\FreeScanResults;
use App\Support\LookupHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FreeScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_results_go_only_to_the_scanned_inbox_and_never_to_the_page(): void
    {
        Notification::fake();

        $this->post(route('free-scan.store'), ['email' => 'Visitor@Example.fr', 'pow' => $this->solvedPow()])->assertRedirect(route('free-scan.sent'));

        Notification::assertSentOnDemand(FreeScanResults::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'visitor@example.fr');
        $this->get(route('free-scan.sent'))->assertOk()->assertDontSee('fuite DemoShop');

        // Only a hash is stored, never the address.
        $this->assertDatabaseMissing('free_scans', ['email_hash' => 'visitor@example.fr']);
        $this->assertStringNotContainsString('visitor', FreeScan::sole()->email_hash);
    }

    public function test_an_address_gets_at_most_one_results_email_per_day(): void
    {
        Notification::fake();

        $this->post(route('free-scan.store'), ['email' => 'victim@example.fr', 'pow' => $this->solvedPow()]);
        $this->post(route('free-scan.store'), ['email' => 'victim@example.fr', 'pow' => $this->solvedPow()])->assertRedirect(route('free-scan.sent'));

        Notification::assertSentOnDemandTimes(FreeScanResults::class, 1);
    }

    public function test_each_ip_is_limited_per_day(): void
    {
        Notification::fake();
        foreach (range(1, 3) as $i) {
            $this->post(route('free-scan.store'), ['email' => "a{$i}@example.fr"])->assertRedirect();
        }
        $this->post(route('free-scan.store'), ['email' => 'a4@example.fr'])->assertStatus(429);
    }

    public function test_the_anti_bot_check_is_required_and_single_use(): void
    {
        Notification::fake();
        $this->post(route('free-scan.store'), ['email' => 'a@example.fr'])->assertSessionHasErrors('email');

        $pow = $this->solvedPow();
        $this->post(route('free-scan.store'), ['email' => 'b@example.fr', 'pow' => $pow])->assertSessionHasNoErrors();
        // A solved challenge cannot be replayed, and a forged one is refused.
        $this->post(route('free-scan.store'), ['email' => 'c@example.fr', 'pow' => $pow])->assertSessionHasErrors('email');
        $this->travel(2)->days();
        $this->post(route('free-scan.store'), ['email' => 'd@example.fr', 'pow' => 'forged'])->assertSessionHasErrors('email');

        Notification::assertSentOnDemandTimes(FreeScanResults::class, 1);
    }

    public function test_bots_filling_the_honeypot_are_rejected(): void
    {
        Notification::fake();
        $this->post(route('free-scan.store'), ['email' => 'a@example.fr', 'website' => 'http://spam'])->assertSessionHasErrors('website');
        Notification::assertNothingSent();
    }

    public function test_the_email_link_creates_an_account_with_the_address_already_verified(): void
    {
        $scan = FreeScan::create(['email_hash' => LookupHash::email('visitor@example.fr'), 'ip_hash' => 'x']);
        $url = URL::temporarySignedRoute('free-scan.claim', now()->addDay(), ['freeScan' => $scan->id, 'e' => Crypt::encryptString('visitor@example.fr')]);

        $this->get($url)->assertRedirect(route('register'));
        $this->post('/register', [
            'name' => 'Visitor', 'email' => 'visitor@example.fr', 'terms' => '1',
            'password' => 'correct horse battery staple', 'password_confirmation' => 'correct horse battery staple',
        ])->assertRedirect();

        $user = User::sole();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->assets()->sole()->isVerified());
        $this->assertNotNull($scan->fresh()->claimed_at);
    }

    public function test_a_claim_link_cannot_verify_a_different_address(): void
    {
        $scan = FreeScan::create(['email_hash' => LookupHash::email('visitor@example.fr'), 'ip_hash' => 'x']);
        $url = URL::temporarySignedRoute('free-scan.claim', now()->addDay(), ['freeScan' => $scan->id, 'e' => Crypt::encryptString('visitor@example.fr')]);
        $this->get($url);

        $this->post('/register', [
            'name' => 'Attacker', 'email' => 'someone-else@example.fr', 'terms' => '1',
            'password' => 'correct horse battery staple', 'password_confirmation' => 'correct horse battery staple',
        ]);

        $this->assertFalse(User::sole()->hasVerifiedEmail());
    }
}
