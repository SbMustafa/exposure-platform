<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ScanStatus;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Finding;
use App\Models\FreeScan;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\StaffAuditLog;
use App\Models\User;
use App\Notifications\SupportAccessRequested;
use App\Services\PlatformSettings;
use App\Services\SessionManager;
use App\Support\DomainName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform back-office. Staff never browse customer data freely: the detail of an account
 * (assets, findings) needs the customer's approval, lasts 24 hours, and every action is logged.
 */
class AdminController extends Controller
{
    public function dashboard(): View
    {
        $paid = fn ($model) => $model::whereIn('subscription_status', ['active', 'trialing', 'past_due'])->count();

        return view('admin.dashboard', [
            'metrics' => [
                'Comptes' => User::whereNull('staff_role')->count(),
                'Inscriptions (7 jours)' => User::where('created_at', '>', now()->subWeek())->count(),
                'Organisations' => Organization::count(),
                'Abonnements payants' => $paid(User::class) + $paid(Organization::class),
                'Éléments surveillés' => Asset::verified()->count(),
                'Analyses (24 h)' => Scan::where('created_at', '>', now()->subDay())->count(),
                'Analyses en échec (24 h)' => Scan::where('status', ScanStatus::Failed)->where('created_at', '>', now()->subDay())->count(),
                'Problèmes ouverts' => Finding::open()->count(),
                'Scans gratuits (7 jours)' => FreeScan::where('created_at', '>', now()->subWeek())->count(),
            ],
            'failedScans' => Scan::with('asset:id,type')->where('status', ScanStatus::Failed)->latest()->limit(10)->get(['id', 'asset_id', 'error', 'trigger', 'created_at']),
        ]);
    }

    public function users(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('admin.users', [
            'users' => User::query()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('email', 'like', '%'.mb_strtolower($q).'%')->orWhereRaw('lower(name) like ?', ['%'.mb_strtolower($q).'%'])))
                ->withCount(['assets', 'organizations'])->latest()->paginate(30)->withQueryString(),
            'q' => $q,
        ]);
    }

    /** Account page: metadata always; assets and findings only under an approved, unexpired grant. */
    public function user(User $user): View
    {
        $grant = $user->supportGrants()->where('staff_id', auth()->id())->latest()->first();
        $active = $grant?->isActive() ?? false;
        if ($active) {
            StaffAuditLog::record('customer.data_viewed', $user->email, ['grant' => $grant->id]);
        }

        return view('admin.user', [
            'user' => $user->loadCount(['assets', 'findings', 'organizations']),
            'organizations' => $user->organizations()->get(),
            'grant' => $grant,
            'assets' => $active ? $user->assets()->get() : collect(),
            'findings' => $active ? $user->findings()->open()->with('asset')->limit(100)->get() : collect(),
        ]);
    }

    public function requestAccess(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:255']]);
        abort_if($user->staff_role !== null, 422);

        $grant = $user->supportGrants()->create(['staff_id' => auth()->id(), 'reason' => $data['reason']]);
        $user->notify(new SupportAccessRequested($grant->id, $data['reason']));
        StaffAuditLog::record('customer.access_requested', $user->email, ['reason' => $data['reason']]);

        return back()->with('status', __('Demande envoyée. Le client doit l’accepter depuis son espace.'));
    }

    public function suspend(Request $request, User $user, SessionManager $sessions): RedirectResponse
    {
        abort_if($user->staff_role !== null, 422, __('Un compte du personnel ne se suspend pas d’ici.'));
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        $user->forceFill(['suspended_at' => now(), 'suspension_reason' => $data['reason']])->save();
        $sessions->revokeAll($user);
        StaffAuditLog::record('customer.suspended', $user->email, ['reason' => $data['reason']]);

        return back()->with('status', __('Compte suspendu et déconnecté partout.'));
    }

    public function unsuspend(User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        StaffAuditLog::record('customer.unsuspended', $user->email);

        return back()->with('status', __('Compte réactivé.'));
    }

    public function organizations(): View
    {
        return view('admin.organizations', [
            'organizations' => Organization::withCount(['members', 'assets'])->latest()->paginate(30),
        ]);
    }

    public function operations(PlatformSettings $settings): View
    {
        return view('admin.operations', [
            'modules' => collect(PlatformSettings::MODULES)->mapWithKeys(fn ($m) => [$m => $settings->moduleEnabled($m)]),
            'blocked' => DB::table('blocked_domains')->orderBy('domain')->get(),
            'queue' => [
                'queued' => Scan::where('status', ScanStatus::Queued)->count(),
                'running' => Scan::where('status', ScanStatus::Running)->count(),
            ],
            'providers' => ['Fuites' => config('providers.breach.driver'), 'Stealer logs' => config('providers.stealer.driver')],
        ]);
    }

    public function toggleModule(Request $request, PlatformSettings $settings): RedirectResponse
    {
        $data = $request->validate(['module' => ['required', Rule::in(PlatformSettings::MODULES)], 'enabled' => ['required', 'boolean']]);
        $settings->set('module.'.$data['module'], $data['enabled'] ? '1' : '0');
        StaffAuditLog::record($data['enabled'] ? 'module.enabled' : 'module.disabled', $data['module']);

        return back()->with('status', __('Module mis à jour.'));
    }

    public function blockDomain(Request $request): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:253'], 'reason' => ['required', 'string', 'min:5', 'max:255']]);
        $domain = DomainName::normalize($data['domain']);
        if ($domain === null) {
            return back()->withErrors(['domain' => __('Domaine invalide.')]);
        }

        DB::table('blocked_domains')->updateOrInsert(['domain' => $domain], ['reason' => $data['reason'], 'staff_id' => auth()->id(), 'created_at' => now()]);
        StaffAuditLog::record('domain.blocked', $domain, ['reason' => $data['reason']]);

        return back()->with('status', __(':domain ne sera plus analysé.', ['domain' => $domain]));
    }

    public function unblockDomain(Request $request): RedirectResponse
    {
        $domain = (string) $request->validate(['domain' => ['required', 'string']])['domain'];
        DB::table('blocked_domains')->where('domain', $domain)->delete();
        StaffAuditLog::record('domain.unblocked', $domain);

        return back();
    }

    public function auditLog(): View
    {
        return view('admin.audit', ['logs' => StaffAuditLog::with('staff:id,email')->latest('created_at')->latest('id')->paginate(50)]);
    }
}
