<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Plans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private function signedPost(array $event, string $secret = 'whsec_test')
    {
        $payload = json_encode($event);
        $ts = time();
        $sig = hash_hmac('sha256', "{$ts}.{$payload}", $secret);

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    public function test_without_stripe_people_get_the_default_plan_and_organizations_business(): void
    {
        config(['services.stripe.secret' => null]);
        $plans = app(Plans::class);

        $this->assertSame('personal', $plans->of(User::factory()->create()));
        $this->assertSame('business', $plans->of(Organization::create(['name' => 'X'])));
    }

    public function test_with_stripe_an_organization_without_subscription_is_paused_after_its_trial(): void
    {
        config(['services.stripe.secret' => 'sk_test_x']);
        $plans = app(Plans::class);
        $org = Organization::create(['name' => 'X']);
        $org->forceFill(['plan' => 'business', 'trial_ends_at' => now()->addDays(3)])->save();
        $this->assertSame('business', $plans->of($org));

        $org->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $this->assertSame('inactive', $plans->of($org->fresh()));
        $this->assertSame('free', $plans->of(User::factory()->create()));
    }

    public function test_webhooks_with_a_bad_signature_are_rejected(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test']);
        $this->signedPost(['type' => 'customer.subscription.updated'], 'whsec_wrong')->assertStatus(400);
        $this->postJson('/stripe/webhook', ['type' => 'customer.subscription.updated'])->assertStatus(400);
    }

    public function test_a_subscription_webhook_activates_the_plan(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_test', 'plans.business.stripe_price' => 'price_business']);
        $org = Organization::create(['name' => 'X']);

        $this->signedPost([
            'id' => 'evt_1', 'object' => 'event', 'type' => 'customer.subscription.updated',
            'data' => ['object' => [
                'id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1', 'status' => 'active', 'cancel_at_period_end' => false, 'trial_end' => null,
                'metadata' => ['billable' => 'org:'.$org->id, 'plan' => 'business'],
                'items' => ['data' => [['price' => ['id' => 'price_business'], 'current_period_end' => now()->addMonth()->timestamp]]],
            ]],
        ])->assertOk();

        $org->refresh();
        $this->assertSame('active', $org->subscription_status);
        $this->assertSame('business', $org->plan);
        $this->assertSame('cus_1', $org->stripe_customer_id);
        $this->assertTrue($org->current_period_end->isFuture());
    }
}
