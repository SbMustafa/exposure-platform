<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessFreeScan;
use App\Models\FreeScan;
use App\Services\Domain\FreeDomainTeaser;
use App\Services\PlatformSettings;
use App\Support\DomainName;
use App\Support\LookupHash;
use App\Support\ProofOfWork;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FreeScanController extends Controller
{
    /**
     * Landing-page scan. The page always gives the same answer ("check your inbox"),
     * so it never reveals anything about the address typed.
     */
    public function store(Request $request, ProofOfWork $pow): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254'],
            'website' => ['nullable', 'max:0'], // honeypot: bots fill every field
        ]);

        if (! $pow->verify($request->input('pow'))) {
            throw ValidationException::withMessages(['email' => __('Vérification anti-robot échouée. Réessayez.')]);
        }

        if (! app(PlatformSettings::class)->moduleEnabled('free_scan')) {
            throw ValidationException::withMessages(['email' => __('L’analyse gratuite est momentanément indisponible.')]);
        }

        $email = LookupHash::normalizeEmail($data['email']);
        $emailHash = LookupHash::email($email);

        // One results email per address per day, so nobody can flood someone else's inbox.
        $recent = FreeScan::where('email_hash', $emailHash)->where('created_at', '>', now()->subDay())->exists();

        if (! $recent) {
            $scan = FreeScan::create([
                'email_hash' => $emailHash,
                'ip_hash' => LookupHash::make('ip', (string) $request->ip()),
            ]);

            ProcessFreeScan::dispatch($scan->id, $email, app()->getLocale());
        }

        return redirect()->route('free-scan.sent');
    }

    /** Domain teaser: passive checks only, counts and email grade only. */
    public function storeDomain(Request $request, ProofOfWork $pow, FreeDomainTeaser $teasers): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'website' => ['nullable', 'max:0'],
        ]);

        if (! $pow->verify($request->input('pow'))) {
            throw ValidationException::withMessages(['domain' => __('Vérification anti-robot échouée. Réessayez.')]);
        }

        $domain = DomainName::normalize($data['domain']);
        if ($domain === null) {
            throw ValidationException::withMessages(['domain' => __('Saisissez un nom de domaine valide, par exemple exemple.fr.')]);
        }
        $settings = app(PlatformSettings::class);
        if (! $settings->moduleEnabled('free_scan') || $settings->isDomainBlocked($domain)) {
            throw ValidationException::withMessages(['domain' => __('Ce domaine ne peut pas être analysé.')]);
        }

        return redirect()->route('free-scan.domain', $teasers->start($domain));
    }

    public function showDomain(string $id, FreeDomainTeaser $teasers): View
    {
        $teaser = $teasers->get($id) ?? abort(404);

        return view('free-scan.domain', ['teaser' => $teaser]);
    }

    /** Link from the results email: remembers the proven address, then opens sign-up. */
    public function claim(Request $request, FreeScan $freeScan): RedirectResponse
    {
        try {
            $email = Crypt::decryptString((string) $request->query('e'));
        } catch (DecryptException) {
            abort(403);
        }

        abort_unless(hash_equals($freeScan->email_hash, LookupHash::email($email)), 403);

        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        $request->session()->put('free_scan_claim', ['email' => $email, 'scan' => $freeScan->id]);

        return redirect()->route('register');
    }
}
