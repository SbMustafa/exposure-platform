<?php

namespace App\Services\Billing;

use App\Models\Organization;
use App\Models\User;
use RuntimeException;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Subscriptions through Stripe-hosted pages only: Checkout to subscribe (card, SEPA debit, Apple/Google Pay,
 * VAT handled by Stripe Tax), and the Customer Portal to change plan, update the payment method,
 * download invoices or cancel in a few clicks ("résiliation en trois clics"). No card data touches the platform.
 */
class StripeBilling
{
    public function __construct(private readonly ?StripeClient $stripe = null) {}

    public static function make(): self
    {
        $secret = config('services.stripe.secret');

        return new self($secret ? new StripeClient($secret) : null);
    }

    public function enabled(): bool
    {
        return $this->stripe !== null;
    }

    /** URL of a Checkout page for this plan. */
    public function checkoutUrl(User|Organization $billable, string $plan, string $email): string
    {
        $price = config("plans.{$plan}.stripe_price") ?: throw new RuntimeException("No Stripe price for plan {$plan}.");

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'subscription',
            'line_items' => [['price' => $price, 'quantity' => 1]],
            'customer' => $billable->stripe_customer_id ?: null,
            'customer_email' => $billable->stripe_customer_id ? null : $email,
            'client_reference_id' => self::reference($billable),
            'subscription_data' => ['metadata' => ['billable' => self::reference($billable), 'plan' => $plan]],
            'automatic_tax' => ['enabled' => true],
            'tax_id_collection' => ['enabled' => true],
            'billing_address_collection' => 'required',
            'customer_update' => $billable->stripe_customer_id ? ['address' => 'auto', 'name' => 'auto'] : null,
            'allow_promotion_codes' => true,
            'locale' => app()->getLocale(),
            'success_url' => route('billing.show').'?checkout=success',
            'cancel_url' => route('billing.show'),
        ]);

        return $session->url;
    }

    public function portalUrl(User|Organization $billable): string
    {
        abort_unless($billable->stripe_customer_id, 404);

        return $this->client()->billingPortal->sessions->create([
            'customer' => $billable->stripe_customer_id,
            'return_url' => route('billing.show'),
            'locale' => app()->getLocale(),
        ])->url;
    }

    /** Verifies the signature: a webhook without a valid one is rejected. */
    public function parseWebhook(string $payload, ?string $signature): Event
    {
        return Webhook::constructEvent($payload, (string) $signature, (string) config('services.stripe.webhook_secret'));
    }

    /** Applies a subscription's state to whoever it belongs to. */
    public function syncSubscription(object $subscription): void
    {
        $billable = self::resolve($subscription->metadata->billable ?? null)
            ?? User::where('stripe_customer_id', $subscription->customer)->first()
            ?? Organization::where('stripe_customer_id', $subscription->customer)->first();
        if ($billable === null) {
            return;
        }

        $priceId = $subscription->items->data[0]->price->id ?? null;
        $plan = collect(config('plans'))->search(fn ($p) => is_array($p) && ($p['stripe_price'] ?? null) === $priceId) ?: ($subscription->metadata->plan ?? null);

        $billable->forceFill([
            'stripe_customer_id' => $subscription->customer,
            'stripe_subscription_id' => $subscription->id,
            'subscription_status' => $subscription->status,
            'plan' => $subscription->status === 'canceled' ? null : $plan,
            'current_period_end' => isset($subscription->items->data[0]->current_period_end) ? now()->setTimestamp($subscription->items->data[0]->current_period_end) : null,
            'cancel_at_period_end' => (bool) ($subscription->cancel_at_period_end ?? false),
            'trial_ends_at' => $subscription->trial_end ? now()->setTimestamp($subscription->trial_end) : $billable->trial_ends_at,
        ])->save();
    }

    public function linkCustomer(?string $reference, ?string $customerId): void
    {
        if ($customerId && ($billable = self::resolve($reference)) && ! $billable->stripe_customer_id) {
            $billable->forceFill(['stripe_customer_id' => $customerId])->save();
        }
    }

    public static function reference(User|Organization $billable): string
    {
        return ($billable instanceof Organization ? 'org:' : 'user:').$billable->getKey();
    }

    public static function resolve(?string $reference): User|Organization|null
    {
        if (! $reference || ! preg_match('/^(org|user):(\d+)$/', $reference, $m)) {
            return null;
        }

        return $m[1] === 'org' ? Organization::find($m[2]) : User::find($m[2]);
    }

    private function client(): StripeClient
    {
        return $this->stripe ?? throw new RuntimeException('Stripe is not configured.');
    }
}
