<?php

namespace App\Http\Controllers\Org;

use App\Enums\OrgRole;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Audit;
use App\Services\Plans;
use App\Services\WebhookNotifier;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function __construct(private readonly Audit $audit) {}

    public function create(): View
    {
        return view('org.create');
    }

    public function store(Request $request, Plans $plans): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'siren' => ['nullable', 'digits:9'],
        ]);
        abort_if($request->user()->organizations()->count() >= 20, 422);

        $org = DB::transaction(function () use ($request, $data) {
            $org = Organization::create($data + ['billing_email' => $request->user()->email]);
            // Business trial, no card needed.
            $org->forceFill(['plan' => 'business', 'trial_ends_at' => now()->addDays(config('plans.business_trial_days'))])->save();
            $org->members()->attach($request->user()->id, ['role' => OrgRole::Owner->value]);

            return $org;
        });
        $this->audit->record($org, 'organization.created', $org->name);
        $request->session()->put(Workspace::SESSION_KEY, $org->id);

        return redirect()->route('dashboard')->with('status', __('Organisation créée. Ajoutez votre domaine pour commencer.'));
    }

    /** Switch between the personal space and an organization. */
    public function switch(Request $request): RedirectResponse
    {
        $id = $request->input('organization');
        if ($id) {
            $org = $request->user()->organizations()->findOrFail($id);
            $request->session()->put(Workspace::SESSION_KEY, $org->id);
        } else {
            $request->session()->forget(Workspace::SESSION_KEY);
        }

        return redirect()->route('dashboard');
    }

    public function edit(Workspace $ws): View
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('manage_members');

        return view('org.settings', ['organization' => $ws->organization, 'canDelete' => $ws->can('delete_organization')]);
    }

    public function update(Request $request, Workspace $ws): RedirectResponse
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('manage_members');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'siren' => ['nullable', 'digits:9'],
            'billing_email' => ['nullable', 'email', 'max:254'],
            'monthly_report' => ['nullable', 'boolean'],
            'digest_frequency' => ['required', 'in:daily,weekly'],
            'alert_webhook_type' => ['nullable', 'required_with:alert_webhook_url', 'in:slack,teams'],
            'alert_webhook_url' => ['nullable', 'required_with:alert_webhook_type', 'string', 'max:500', function ($attribute, $value, $fail) use ($request) {
                if (! $this->webhookHostAllowed($request->input('alert_webhook_type'), (string) $value)) {
                    $fail(__('Cette URL ne correspond pas à un webhook Slack ou Teams valide.'));
                }
            }],
            'brand_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:512', 'dimensions:max_width=2000,max_height=2000'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $org = $ws->organization;
        $org->fill([
            'name' => $data['name'],
            'siren' => $data['siren'] ?? null,
            'billing_email' => $data['billing_email'] ?? null,
            'digest_frequency' => $data['digest_frequency'],
            'monthly_report' => $request->boolean('monthly_report'),
        ]);
        $newType = $data['alert_webhook_type'] ?? null;
        $newUrl = $data['alert_webhook_url'] ?? null;
        if ($newUrl !== $org->alert_webhook_url || $newType !== $org->alert_webhook_type) {
            $org->alert_webhook_failing_since = null; // a changed webhook starts clean
        }
        $org->alert_webhook_type = $newType;
        $org->alert_webhook_url = $newUrl;

        // White-label branding for the client-facing reports.
        $org->brand_color = $data['brand_color'] ?? null;
        if ($request->boolean('remove_logo')) {
            $this->deleteLogo($org);
        }
        if ($request->hasFile('logo')) {
            $this->deleteLogo($org); // replace any previous file, whatever its extension
            $ext = $request->file('logo')->extension() === 'png' ? 'png' : 'jpg';
            $org->brand_logo_path = $request->file('logo')->storeAs('branding', $org->id.'.'.$ext, 'local');
        }

        $org->save();
        $this->audit->record($org, 'organization.updated', $org->name, array_keys($org->getChanges()));

        return back()->with('status', __('Paramètres enregistrés.'));
    }

    /** Sends a test message to the configured webhook so an admin can confirm delivery. */
    public function testWebhook(Workspace $ws, WebhookNotifier $notifier): RedirectResponse
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('manage_members');
        abort_unless($ws->organization->hasWebhook(), 404);

        $ok = $notifier->test($ws->organization);
        $this->audit->record($ws->organization, 'organization.webhook_tested', $ok ? 'ok' : 'failed');

        return back()->with('status', $ok
            ? __('Message de test envoyé dans votre canal.')
            : __('Échec de l’envoi. Vérifiez l’URL du webhook.'));
    }

    /** Defense in depth over SafeHttp's SSRF guard: only the providers' real webhook hosts. */
    private function deleteLogo(Organization $org): void
    {
        if ($org->brand_logo_path) {
            Storage::disk('local')->delete($org->brand_logo_path);
            $org->brand_logo_path = null;
        }
    }

    private function webhookHostAllowed(?string $type, string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || ! empty($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host']);

        return match ($type) {
            'slack' => $host === 'hooks.slack.com',
            'teams' => str_ends_with($host, '.webhook.office.com')
                || str_ends_with($host, '.logic.azure.com')
                || $host === 'outlook.office.com',
            default => false,
        };
    }

    /** Deleting the organization deletes all its assets, findings, reports and audit trail. */
    public function destroy(Request $request, Workspace $ws): RedirectResponse
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('delete_organization');
        $request->validate(['confirm_name' => ['required', 'in:'.$ws->organization->name]], ['confirm_name.in' => __('Le nom ne correspond pas.')]);

        $ws->organization->delete();
        $request->session()->forget(Workspace::SESSION_KEY);

        return redirect()->route('dashboard')->with('status', __('Organisation supprimée.'));
    }
}
