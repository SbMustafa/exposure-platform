<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Enums\ScanStatus;
use App\Models\Asset;
use App\Notifications\VerifyDomainByEmail;
use App\Services\Audit;
use App\Services\Domain\DomainVerifier;
use App\Services\Findings\ScoreCalculator;
use App\Services\Plans;
use App\Services\PlatformSettings;
use App\Services\ScanLauncher;
use App\Services\SecurityLog;
use App\Support\DomainName;
use App\Support\LookupHash;
use App\Support\PhoneNumber;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function index(Workspace $ws, Plans $plans): View
    {
        return view('assets.index', [
            'assets' => $ws->owner()->assets()->monitored()->where('is_employee', false)->withCount(['findings as open_findings_count' => fn ($q) => $q->open()])->orderBy('created_at')->get(),
            'limit' => $plans->limit($ws->owner(), 'emails'),
            'domainLimit' => $plans->limit($ws->owner(), 'domains'),
            'usernameLimit' => $plans->limit($ws->owner(), 'usernames'),
            'canManage' => $ws->can('manage_assets'),
            'canScan' => $ws->can('run_scans'),
        ]);
    }

    /**
     * Email addresses are analysed on the user's own declaration (product decision, 2026-12-01: no confirmation
     * link). Same safeguards as usernames: recorded attestation, plan limit, monthly cap on additions.
     */
    public const EMAIL_ADDS_PER_MONTH = 10;

    public function store(Request $request, Workspace $ws, Plans $plans, ScanLauncher $scans): RedirectResponse
    {
        $ws->authorize('manage_assets');
        $user = $ws->owner();
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'attest' => ['accepted'],
        ], ['attest.accepted' => __('Cochez la case pour certifier que cette adresse est la vôtre.')]);
        $attributes = Asset::emailAttributes($data['email']);

        $quota = 'email-adds:'.$ws->user->id;
        if (RateLimiter::tooManyAttempts($quota, self::EMAIL_ADDS_PER_MONTH)) {
            throw ValidationException::withMessages(['email' => __('Vous avez ajouté :max adresses ce mois-ci. Réessayez plus tard.', ['max' => self::EMAIL_ADDS_PER_MONTH])]);
        }

        $limit = $plans->limit($user, 'emails');
        if ($user->assets()->where('type', AssetType::Email)->count() >= $limit) {
            throw ValidationException::withMessages(['email' => __('Votre offre permet de surveiller :limit adresses email. Passez à l’offre supérieure pour en ajouter.', ['limit' => $limit])]);
        }

        if ($user->assets()->where('type', AssetType::Email)->where('value_hash', $attributes['value_hash'])->exists()) {
            throw ValidationException::withMessages(['email' => __('Cette adresse est déjà dans votre liste.')]);
        }

        RateLimiter::hit($quota, 30 * 86400);
        $asset = $user->assets()->create([...$attributes, 'status' => AssetStatus::Verified, 'verification_method' => 'attestation', 'verified_at' => now()]);
        $this->log($ws, 'asset_attested', $asset->display_value);
        $scans->start($asset, 'asset_verified');

        return redirect()->route('assets.index')->with('status', __('Analyse de :email en cours.', ['email' => $asset->display_value]));
    }

    public function storeDomain(Request $request, Workspace $ws, Plans $plans): RedirectResponse
    {
        $ws->authorize('manage_assets');
        $user = $ws->owner();
        $data = $request->validate(['domain' => ['required', 'string', 'max:253']]);
        $domain = DomainName::normalize($data['domain']);
        if ($domain === null) {
            throw ValidationException::withMessages(['domain' => __('Saisissez un nom de domaine valide, par exemple exemple.fr.')]);
        }

        $limit = $plans->limit($user, 'domains');
        if ($user->assets()->where('type', AssetType::Domain)->count() >= $limit) {
            throw ValidationException::withMessages(['domain' => $limit === 0 && ! $ws->isOrganization()
                ? __('La surveillance de domaines fait partie de l’offre Business : créez une organisation.')
                : __('Votre offre permet de surveiller :limit domaines.', ['limit' => $limit])]);
        }

        if (app(PlatformSettings::class)->isDomainBlocked($domain)) {
            throw ValidationException::withMessages(['domain' => __('Le propriétaire de ce domaine a demandé qu’il ne soit pas analysé.')]);
        }
        $attributes = Asset::domainAttributes($domain);
        if ($user->assets()->where('type', AssetType::Domain)->where('value_hash', $attributes['value_hash'])->exists()) {
            throw ValidationException::withMessages(['domain' => __('Ce domaine est déjà dans votre liste.')]);
        }

        $asset = $user->assets()->create([...$attributes, 'status' => AssetStatus::Pending]);
        $this->log($ws, 'asset_added', $domain);

        return redirect()->route('assets.show', $asset);
    }

    /**
     * Usernames are searched on the user's own declaration (product decision, 2026-12-01: no proof in a
     * profile bio). Safeguards instead: a recorded attestation, the plan limit, and at most
     * USERNAME_ADDS_PER_MONTH additions a month so the feature cannot be used to look people up one after another.
     */
    public const USERNAME_ADDS_PER_MONTH = 10;

    public function storeUsername(Request $request, Workspace $ws, Plans $plans, ScanLauncher $scans): RedirectResponse
    {
        $ws->authorize('manage_assets');
        $data = $request->validate([
            'username' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{1,38}$/'],
            'attest' => ['accepted'],
        ], [
            'username.regex' => __('Lettres, chiffres, points, tirets et soulignés uniquement (2 à 39 caractères).'),
            'attest.accepted' => __('Cochez la case pour certifier que ce nom d’utilisateur est le vôtre.'),
        ]);
        $owner = $ws->owner();

        $quota = 'username-adds:'.$ws->user->id;
        if (RateLimiter::tooManyAttempts($quota, self::USERNAME_ADDS_PER_MONTH)) {
            throw ValidationException::withMessages(['username' => __('Vous avez ajouté :max noms d’utilisateur ce mois-ci. Réessayez plus tard.', ['max' => self::USERNAME_ADDS_PER_MONTH])]);
        }

        $limit = $plans->limit($owner, 'usernames');
        if ($owner->assets()->where('type', AssetType::Username)->count() >= $limit) {
            throw ValidationException::withMessages(['username' => $limit === 0
                ? __('La recherche de comptes par nom d’utilisateur est réservée à l’espace personnel (offre Personal).')
                : __('Votre offre permet de surveiller :limit noms d’utilisateur.', ['limit' => $limit])]);
        }
        $attributes = Asset::usernameAttributes($data['username']);
        if ($owner->assets()->where('type', AssetType::Username)->where('value_hash', $attributes['value_hash'])->exists()) {
            throw ValidationException::withMessages(['username' => __('Ce nom d’utilisateur est déjà dans votre liste.')]);
        }

        RateLimiter::hit($quota, 30 * 86400);
        $asset = $owner->assets()->create([
            ...$attributes,
            'status' => AssetStatus::Verified,
            'verification_method' => 'attestation',
            'verified_at' => now(),
        ]);
        // The attestation is kept in the security log (who, when, from which IP).
        $this->log($ws, 'asset_attested', $asset->display_value);
        $scans->start($asset, 'asset_verified');

        return redirect()->route('assets.show', $asset)->with('status', __('Recherche des comptes au nom de :user en cours (une minute environ).', ['user' => $asset->value]));
    }

    public function storePhone(Request $request, Workspace $ws, ScanLauncher $scans): RedirectResponse
    {
        $ws->authorize('manage_assets');
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'attest' => ['accepted'],
        ], ['attest.accepted' => __('Cochez la case pour certifier que ce numéro est le vôtre.')]);
        $phone = PhoneNumber::normalize($data['phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('Saisissez un numéro de téléphone valide.')]);
        }
        $owner = $ws->owner();
        $attributes = Asset::phoneAttributes($phone);

        $quota = 'phone-adds:'.$ws->user->id;
        if (RateLimiter::tooManyAttempts($quota, self::EMAIL_ADDS_PER_MONTH)) {
            throw ValidationException::withMessages(['phone' => __('Limite mensuelle atteinte. Réessayez plus tard.')]);
        }
        if ($owner->assets()->where('type', AssetType::Phone)->where('value_hash', $attributes['value_hash'])->exists()) {
            throw ValidationException::withMessages(['phone' => __('Ce numéro est déjà dans votre liste.')]);
        }
        RateLimiter::hit($quota, 30 * 86400);

        $asset = $owner->assets()->create([...$attributes, 'status' => AssetStatus::Verified, 'verification_method' => 'attestation', 'verified_at' => now()]);
        $this->log($ws, 'asset_attested', $asset->display_value);
        $scans->start($asset, 'asset_verified');

        return redirect()->route('assets.index')->with('status', __('Analyse du numéro en cours.'));
    }

    /**
     * An email or username still pending (added before confirmation was dropped): the owner attests,
     * the analysis starts. Domains always need a real proof.
     */
    public function attest(Request $request, Asset $asset, ScanLauncher $scans, Workspace $ws): RedirectResponse
    {
        $this->authorizeOwner($ws, $asset, 'manage_assets');
        abort_unless(in_array($asset->type, [AssetType::Email, AssetType::Username], true) && ! $asset->is_employee, 404);
        $isEmail = $asset->type === AssetType::Email;
        $request->validate(['attest' => ['accepted']], ['attest.accepted' => $isEmail
            ? __('Cochez la case pour certifier que cette adresse est la vôtre.')
            : __('Cochez la case pour certifier que ce nom d’utilisateur est le vôtre.')]);

        $max = $isEmail ? self::EMAIL_ADDS_PER_MONTH : self::USERNAME_ADDS_PER_MONTH;
        $quota = ($isEmail ? 'email-adds:' : 'username-adds:').$ws->user->id;
        if (RateLimiter::tooManyAttempts($quota, $max)) {
            return back()->withErrors(['attest' => __('Limite mensuelle atteinte (:max). Réessayez plus tard.', ['max' => $max])]);
        }
        RateLimiter::hit($quota, 30 * 86400);

        if (! $asset->isVerified()) {
            $asset->update(['status' => AssetStatus::Verified, 'verification_method' => 'attestation', 'verified_at' => now()]);
            $this->log($ws, 'asset_attested', $asset->display_value);
        }
        $scans->start($asset, 'asset_verified');

        return back()->with('status', $isEmail
            ? __('Analyse de :email en cours.', ['email' => $asset->display_value])
            : __('Recherche des comptes au nom de :user en cours (une minute environ).', ['user' => $asset->value]));
    }

    /** Domain / username page: how to prove ownership while pending, the results once verified. */
    public function show(Asset $asset, DomainVerifier $verifier, Workspace $ws): View
    {
        $this->authorizeOwner($ws, $asset);
        abort_unless(in_array($asset->type, [AssetType::Domain, AssetType::Username, AssetType::Email, AssetType::Phone], true), 404);

        if (in_array($asset->type, [AssetType::Email, AssetType::Phone], true)) {
            $findings = $asset->findings()->get()->sortBy(fn ($f) => [$f->status->isOpen() ? 0 : 1, -$f->severity->rank(), -($f->occurred_on?->timestamp ?? 0)]);

            return view('assets.email', [
                'asset' => $asset,
                // Grouped by kind of exposure, in the order a person should read them.
                'groups' => collect([
                    'stealer' => ['Logiciels espions', 'bug', $findings->where('module', 'stealer')],
                    'breach' => ['Fuites de données', 'database', $findings->where('module', 'breach')->where('type', '!=', 'paste')],
                    'paste' => ['Publications sur des sites de partage', 'document', $findings->where('type', 'paste')],
                ])->filter(fn ($g) => $g[2]->isNotEmpty()),
                'openCount' => $findings->filter(fn ($f) => $f->status->isOpen())->count(),
                'passwordCount' => $findings->filter(fn ($f) => $f->status->isOpen() && $f->type === 'breach_password')->count(),
                'breachCount' => $findings->filter(fn ($f) => $f->status->isOpen() && $f->module === 'breach' && $f->type !== 'paste')->count(),
                'stealerCount' => $findings->filter(fn ($f) => $f->status->isOpen() && $f->module === 'stealer')->count(),
                'dataTypes' => $findings->filter(fn ($f) => $f->status->isOpen())->flatMap(fn ($f) => $f->data_types ?? [])->unique()->values(),
                'scanning' => $asset->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists(),
                'canScan' => $ws->can('run_scans'),
                // Clear-text password reveal: super-admin, own/verified address (any added address in local dev).
                'canRevealPasswords' => LeakedPasswordController::isEligible($ws, $asset),
            ]);
        }

        if ($asset->type === AssetType::Username) {
            return view('assets.username', [
                'asset' => $asset,
                'accounts' => $asset->findings()->where('module', 'footprint')->get()->sortBy(fn ($f) => [$f->status->isOpen() ? 0 : 1, $f->evidence['site'] ?? '']),
                'scanning' => $asset->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists(),
                'lastScan' => $asset->scans()->where('status', ScanStatus::Completed)->latest()->first(),
            ]);
        }

        $snapshot = $asset->snapshots()->latest('created_at')->latest('id')->first();

        return view('assets.domain', [
            'asset' => $asset,
            'txtValue' => $verifier->txtValue($asset),
            'filePath' => DomainVerifier::FILE_PATH,
            'mailboxes' => DomainVerifier::MAILBOXES,
            'snapshot' => $snapshot?->data,
            'snapshotAt' => $snapshot?->created_at,
            'scanning' => $asset->scans()->whereIn('status', [ScanStatus::Queued, ScanStatus::Running])->exists(),
            'openCount' => $asset->findings()->open()->count(),
        ]);
    }

    public function verifyDomain(Request $request, Asset $asset, DomainVerifier $verifier, ScanLauncher $scans, Workspace $ws): RedirectResponse
    {
        $this->authorizeOwner($ws, $asset, 'manage_assets');
        abort_unless($asset->type === AssetType::Domain, 404);
        $data = $request->validate([
            'method' => ['required', Rule::in(['dns', 'file', 'email'])],
            'mailbox' => ['required_if:method,email', 'nullable', Rule::in(DomainVerifier::MAILBOXES)],
        ]);

        $key = 'domain-verify:'.$asset->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->with('status', __('Trop de tentatives. Réessayez dans quelques minutes.'));
        }
        RateLimiter::hit($key, 600);

        if ($data['method'] === 'email') {
            $asset->update(['verification_method' => 'email', 'verification_sent_at' => now()]);
            Notification::route('mail', $data['mailbox'].'@'.$asset->value)->notify((new VerifyDomainByEmail($asset))->locale(app()->getLocale()));

            return back()->with('status', __('Lien envoyé à :mailbox@:domain. Ouvrez-le en étant connecté à ce compte.', ['mailbox' => $data['mailbox'], 'domain' => $asset->value]));
        }

        $ok = $data['method'] === 'dns' ? $verifier->checkDns($asset) : $verifier->checkFile($asset);
        if (! $ok) {
            return back()->withErrors(['verification' => $data['method'] === 'dns'
                ? __('Enregistrement TXT introuvable. La propagation DNS peut prendre jusqu’à une heure : réessayez plus tard.')
                : __('Fichier introuvable ou contenu incorrect à l’adresse indiquée.')]);
        }

        $asset->update([
            'status' => AssetStatus::Verified, 'verification_method' => $data['method'], 'verified_at' => now(),
            'last_verification_check_at' => now(), 'reverify_at' => null,
        ]);
        $this->log($ws, 'asset_verified', $asset->value);
        $scans->start($asset, 'asset_verified');

        return redirect()->route('assets.show', $asset)->with('status', __(':domain est vérifié. Première analyse en cours (quelques minutes).', ['domain' => $asset->value]));
    }

    /** Signed link from the verification email. The clicker must be logged in as the owner. */
    public function verify(Request $request, Asset $asset, ScanLauncher $scans): RedirectResponse
    {
        // Link from an email: works from whichever workspace, as long as the user may manage this asset there.
        $ws = Workspace::of($request->user(), $asset);
        abort_unless($ws?->can('manage_assets'), 404);
        $request->session()->put(Workspace::SESSION_KEY, $ws->organization?->id);
        abort_unless(hash_equals(substr($asset->value_hash, 0, 16), (string) $request->query('h')), 403);

        if (! $asset->isVerified()) {
            $asset->update([
                'status' => AssetStatus::Verified, 'verified_at' => now(), 'reverify_at' => now()->addMonths(12),
                'verification_method' => $asset->type === AssetType::Domain ? 'email' : 'email_link',
            ]);
            $scans->start($asset, 'asset_verified');
            $this->log($ws, 'asset_verified', $asset->display_value);
        }

        return redirect()->route('dashboard')->with('status', __(':email est confirmée. Première analyse en cours.', ['email' => $asset->display_value]));
    }

    public function scan(Asset $asset, ScanLauncher $scans, Workspace $ws): RedirectResponse
    {
        $this->authorizeOwner($ws, $asset, 'run_scans');
        abort_unless($asset->isVerified(), 409);

        $key = 'manual-scan:'.$asset->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return back()->with('status', __('Cette adresse a été analysée il y a moins de 10 minutes.'));
        }
        RateLimiter::hit($key, 600);

        $scans->start($asset, 'manual');
        if ($ws->organization) {
            app(Audit::class)->record($ws->organization, 'asset.scan_started', $asset->display_value);
        }

        return back()->with('status', __('Analyse lancée pour :email.', ['email' => $asset->display_value]));
    }

    public function destroy(Request $request, Asset $asset, ScoreCalculator $scores, Workspace $ws): RedirectResponse
    {
        $this->authorizeOwner($ws, $asset, 'manage_assets');
        abort_if(! $ws->isOrganization() && $asset->type === AssetType::Email && $asset->value_hash === LookupHash::email($request->user()->email), 422, __('L’adresse du compte ne peut pas être retirée.'));

        // Deleting an asset deletes its findings (cascade) and stops its monitoring.
        $asset->delete();
        $this->log($ws, 'asset_removed', $asset->display_value);
        $scores->snapshot($ws->owner());

        return redirect()->route('assets.index')->with('status', __('Élément retiré. Ses résultats ont été supprimés.'));
    }

    private function authorizeOwner(Workspace $ws, Asset $asset, ?string $ability = null): void
    {
        // 404 rather than 403: do not confirm that someone else's asset exists.
        abort_unless($ws->owns($asset), 404);
        if ($ability) {
            $ws->authorize($ability);
        }
    }

    /** Personal security log, or the organization's audit trail. */
    private function log(Workspace $ws, string $event, string $target): void
    {
        $ws->organization
            ? app(Audit::class)->record($ws->organization, 'asset.'.str_replace('asset_', '', $event), $target)
            : app(SecurityLog::class)->record($ws->user, $event, ['asset' => $target]);
    }
}
