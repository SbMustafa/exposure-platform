<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Services\Audit;
use App\Services\Billing\StripeBilling;
use App\Services\Plans;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class BillingController extends Controller
{
    public function show(Workspace $ws, Plans $plans): View
    {
        $ws->authorize('manage_billing');
        $billable = $ws->owner();

        return view('billing.show', [
            'billable' => $billable,
            'plan' => $plans->of($billable),
            'enabled' => $plans->billingEnabled(),
            'offers' => $ws->isOrganization() ? ['business'] : ['personal'],
        ]);
    }

    public function checkout(Request $request, Workspace $ws, Audit $audit): RedirectResponse
    {
        $ws->authorize('manage_billing');
        $data = $request->validate(['plan' => ['required', Rule::in($ws->isOrganization() ? ['business'] : ['personal'])]]);
        $billing = StripeBilling::make();
        abort_unless($billing->enabled(), 503);

        $email = $ws->organization?->billing_email ?: $ws->user->email;
        if ($ws->organization) {
            $audit->record($ws->organization, 'billing.checkout_started', $data['plan']);
        }

        return redirect()->away($billing->checkoutUrl($ws->owner(), $data['plan'], $email));
    }

    /** Stripe's portal: change plan, payment method, invoices, and cancellation in a few clicks. */
    public function portal(Workspace $ws): RedirectResponse
    {
        $ws->authorize('manage_billing');
        $billing = StripeBilling::make();
        abort_unless($billing->enabled(), 503);

        return redirect()->away($billing->portalUrl($ws->owner()));
    }

    public function webhook(Request $request): Response
    {
        $billing = StripeBilling::make();
        try {
            $event = $billing->parseWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (Throwable) {
            return response('invalid signature', 400);
        }

        try {
            $object = $event->data->object;
            match ($event->type) {
                'checkout.session.completed' => $billing->linkCustomer($object->client_reference_id ?? null, $object->customer ?? null),
                'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted' => $billing->syncSubscription($object),
                'invoice.payment_failed' => $this->paymentFailed($object),
                default => null,
            };
        } catch (Throwable $e) {
            Log::error('Stripe webhook failed', ['type' => $event->type, 'exception' => class_basename($e)]);

            return response('error', 500); // Stripe retries
        }

        return response('ok');
    }

    private function paymentFailed(object $invoice): void
    {
        $billable = User::where('stripe_customer_id', $invoice->customer)->first()
            ?? Organization::where('stripe_customer_id', $invoice->customer)->first();
        $recipient = $billable instanceof Organization ? $billable->owner() : $billable;
        $recipient?->notify(new PaymentFailed($billable instanceof Organization ? $billable->name : null));
    }
}
