<?php

namespace App\Http\Controllers\Org;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Organization;
use App\Services\Audit;
use App\Services\Breach\BreachSource;
use App\Services\Findings\ScoreCalculator;
use App\Services\Plans;
use App\Services\ScanLauncher;
use App\Support\LookupHash;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Work addresses on the organization's verified domains are monitored without a confirmation from
 * each employee, because the company owns the domain. Employees must be told (information notice).
 * Admins never see an employee's leaked data, only that a leak exists and whether it is fixed.
 */
class EmployeeController extends Controller
{
    private const MAX_IMPORT = 500;

    public function __construct(private readonly Audit $audit, private readonly Plans $plans) {}

    public function index(Workspace $ws): View
    {
        $this->guard($ws, 'view_dashboard');
        $org = $ws->organization;

        return view('org.employees', [
            'employees' => $org->assets()->where('is_employee', true)->monitored()
                ->withCount(['findings as open_findings_count' => fn ($q) => $q->open()])->orderBy('display_value')->get(),
            'offboarded' => $org->assets()->where('is_employee', true)->whereNotNull('offboarded_at')->orderByDesc('offboarded_at')->get(),
            'domains' => $this->verifiedDomains($org),
            'limit' => $this->plans->limit($org, 'employees'),
            'canManage' => $ws->can('manage_assets'),
        ]);
    }

    /** One address per line, optionally followed by ";name" (CSV exports from a directory work as is). */
    public function import(Request $request, Workspace $ws, ScanLauncher $scans): RedirectResponse
    {
        $this->guard($ws, 'manage_assets');
        $data = $request->validate(['emails' => ['required', 'string', 'max:100000']]);

        $rows = collect(preg_split('/\R/', $data['emails']))
            ->map(fn ($line) => array_map('trim', str_getcsv($line, str_contains($line, ';') ? ';' : ',')))
            // Ordinary work addresses only (RFC allows exotic characters nobody uses at work).
            ->filter(fn ($cols) => (bool) preg_match('/^[A-Za-z0-9._%+\'-]{1,64}@[A-Za-z0-9.-]{1,253}$/', $cols[0] ?? ''))
            ->map(fn ($cols) => ['email' => $cols[0], 'label' => $cols[1] ?? null])
            ->take(self::MAX_IMPORT);

        return $this->add($ws, $rows->all(), $scans, 'csv');
    }

    /** Adds the addresses of the domain found in breaches (HIBP domain search). */
    public function importFromBreaches(Workspace $ws, BreachSource $breaches, ScanLauncher $scans): RedirectResponse
    {
        $this->guard($ws, 'manage_assets');
        $rows = [];
        foreach ($this->verifiedDomains($ws->organization) as $domain) {
            try {
                foreach (array_keys($breaches->domainBreaches($domain)) as $alias) {
                    $rows[] = ['email' => $alias.'@'.$domain, 'label' => null];
                }
            } catch (Throwable) {
                return back()->withErrors(['emails' => __('Le fournisseur de fuites ne répond pas. Réessayez plus tard.')]);
            }
        }

        return $this->add($ws, $rows, $scans, 'breaches');
    }

    /** Offboarding: monitoring stops at once; the address and its findings are deleted after 30 days. */
    public function offboard(Asset $asset, Workspace $ws, ScoreCalculator $scores): RedirectResponse
    {
        $this->guard($ws, 'manage_assets');
        abort_unless($ws->owns($asset) && $asset->is_employee, 404);

        $asset->update(['offboarded_at' => now()]);
        $scores->snapshot($ws->organization);
        $this->audit->record($ws->organization, 'employee.offboarded', $asset->display_value);

        return back()->with('status', __(':email n’est plus surveillée. Ses résultats seront supprimés dans 30 jours.', ['email' => $asset->display_value]));
    }

    /** Information notice the employer sends to employees (French labour law: no hidden monitoring). */
    public function notice(Workspace $ws): View
    {
        $this->guard($ws, 'view_dashboard');

        return view('org.notice', ['organization' => $ws->organization, 'domains' => $this->verifiedDomains($ws->organization)]);
    }

    private function add(Workspace $ws, array $rows, ScanLauncher $scans, string $source): RedirectResponse
    {
        $org = $ws->organization;
        $domains = $this->verifiedDomains($org);
        if ($domains === []) {
            return back()->withErrors(['emails' => __('Vérifiez d’abord au moins un domaine de l’organisation.')]);
        }

        $limit = $this->plans->limit($org, 'employees');
        $count = $org->assets()->where('is_employee', true)->monitored()->count();
        $added = $skipped = 0;

        foreach ($rows as $row) {
            $email = LookupHash::normalizeEmail($row['email']);
            $domain = substr(strrchr($email, '@'), 1);
            $attributes = Asset::emailAttributes($email);

            // Only addresses on a domain the organization has proven it owns.
            if (! in_array($domain, $domains, true) || $count >= $limit
                || $org->assets()->where('type', AssetType::Email)->where('value_hash', $attributes['value_hash'])->exists()) {
                $skipped++;

                continue;
            }

            $asset = $org->assets()->create([
                ...$attributes,
                'is_employee' => true,
                'label' => $row['label'] ? mb_substr(strip_tags($row['label']), 0, 120) : null,
                'status' => AssetStatus::Verified,
                'verification_method' => 'org_domain',
                'verified_at' => now(),
            ]);
            $scans->start($asset, 'asset_verified');
            $added++;
            $count++;
        }

        $this->audit->record($org, 'employee.imported', trans_choice(':count adresse|:count adresses', $added), ['source' => $source, 'added' => $added, 'skipped' => $skipped]);

        return back()->with('status', __(':added adresses ajoutées, :skipped ignorées (hors domaines vérifiés, doublons ou limite de l’offre).', ['added' => $added, 'skipped' => $skipped]));
    }

    /** @return list<string> */
    private function verifiedDomains(Organization $org): array
    {
        return $org->assets()->where('type', AssetType::Domain)->verified()->get()->pluck('value')->all();
    }

    private function guard(Workspace $ws, string $ability): void
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize($ability);
    }
}
