<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ConfirmAccountDeletion;
use App\Services\SecurityLog;
use App\Services\SessionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings.account', ['user' => $request->user()]);
    }

    /** GDPR right to portability: everything we hold about the user, as JSON. */
    public function exportJson(Request $request, SecurityLog $log): StreamedResponse
    {
        $user = $request->user();
        $log->record($user, 'data_exported', ['format' => 'json']);

        $data = [
            'exported_at' => now()->toIso8601String(),
            'profile' => $user->only(['name', 'email', 'locale', 'timezone', 'created_at', 'email_verified_at', 'terms_version', 'terms_accepted_at', 'marketing_opt_in', 'digest_frequency', 'quiet_start', 'quiet_end']),
            'security' => [
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'passkeys' => $user->passkeys()->get(['name', 'created_at', 'last_used_at']),
                'known_devices' => $user->knownDevices()->get(['label', 'created_at', 'last_seen_at']),
                'log' => $user->securityEvents()->latest('created_at')->get(['type', 'ip', 'device', 'created_at']),
            ],
            'assets' => $user->assets()->get()->map(fn ($a) => [
                'type' => $a->type->value, 'value' => $a->value, 'status' => $a->status->value,
                'verified_at' => $a->verified_at, 'last_scanned_at' => $a->last_scanned_at, 'created_at' => $a->created_at,
            ]),
            'findings' => $user->findings()->with('asset')->get()->map(fn ($f) => [
                'asset' => $f->asset->value, 'module' => $f->module, 'type' => $f->type, 'title' => $f->title,
                'summary' => $f->summary, 'severity' => $f->severity->value, 'status' => $f->status->value,
                'data_types' => $f->data_types, 'evidence' => $f->evidence, 'source' => $f->source,
                'occurred_on' => $f->occurred_on, 'first_seen_at' => $f->first_seen_at, 'last_seen_at' => $f->last_seen_at,
                'status_reason' => $f->status_reason, 'accepted_until' => $f->accepted_until,
            ]),
            'score_history' => $user->scoreSnapshots()->orderBy('created_at')->get(['score', 'grade', 'counts', 'subscores', 'created_at']),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'mes-donnees-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    public function exportCsv(Request $request, SecurityLog $log): StreamedResponse
    {
        $user = $request->user();
        $log->record($user, 'data_exported', ['format' => 'csv']);

        return response()->streamDownload(function () use ($user) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, ['element', 'titre', 'gravite', 'statut', 'donnees_exposees', 'date_incident', 'vu_la_premiere_fois', 'source'], ';');
            $user->findings()->with('asset')->lazyById(500)->each(function ($f) use ($out) {
                // Neutralise spreadsheet formulas (CSV injection).
                $row = array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, [
                    $f->asset->value, $f->title, $f->severity->value, $f->status->value,
                    implode(', ', $f->data_types ?? []), $f->occurred_on?->toDateString(), $f->first_seen_at->toDateString(), $f->source,
                ]);
                fputcsv($out, $row, ';');
            });
            fclose($out);
        }, 'mes-resultats-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** Step 1: send the confirmation link by email. */
    public function requestDeletion(Request $request, SecurityLog $log): RedirectResponse
    {
        $user = $request->user();
        // An organization must never be left without an owner.
        $owned = $user->organizations()->wherePivot('role', 'owner')->pluck('name');
        if ($owned->isNotEmpty()) {
            return back()->withErrors(['account' => __('Vous êtes propriétaire de : :orgs. Transférez la propriété ou supprimez ces organisations avant de supprimer votre compte.', ['orgs' => $owned->implode(', ')])]);
        }

        $key = 'account-deletion:'.$user->id;
        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 3600);
            $user->notify(new ConfirmAccountDeletion);
            $log->record($user, 'deletion_requested');
        }

        return back()->with('status', __('Un lien de confirmation vient d’être envoyé à :email.', ['email' => $user->email]));
    }

    /** Step 2: the link opens a page with a button (a GET link must never delete: mail scanners open links). */
    public function confirmDeletion(Request $request, User $user): View
    {
        abort_unless($request->user()->is($user), 404);

        return view('settings.confirm-deletion');
    }

    /** Step 3: deactivate now, purge within 30 days. */
    public function destroy(Request $request, User $user, SessionManager $sessions): RedirectResponse
    {
        abort_unless($request->user()->is($user), 404);

        $user->forceFill(['deactivated_at' => now()])->save();
        $sessions->revokeAll($user);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('Votre compte est désactivé. Toutes vos données seront effacées sous 30 jours.'));
    }
}
