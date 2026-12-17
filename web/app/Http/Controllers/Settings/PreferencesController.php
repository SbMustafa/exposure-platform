<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Services\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PreferencesController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.preferences', ['user' => $request->user()]);
    }

    public function update(Request $request, SecurityLog $log): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'locale' => ['required', Rule::in(SetLocale::SUPPORTED)],
            'timezone' => ['required', 'timezone:all'],
            'digest_frequency' => ['required', Rule::in(['daily', 'weekly'])],
            'quiet_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_end'],
            'quiet_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_start', 'different:quiet_start'],
            'quiet_bypass_critical' => ['nullable', 'boolean'],
            'marketing_opt_in' => ['nullable', 'boolean'],
            'id_first_name' => ['nullable', 'string', 'max:80'],
            'id_last_name' => ['nullable', 'string', 'max:80'],
            'id_birth_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'id_city' => ['nullable', 'string', 'max:120'],
        ]);

        // Identity profile: context for the exposure view, never a breach search key on its own.
        $identity = array_filter([
            'first_name' => $data['id_first_name'] ?? null,
            'last_name' => $data['id_last_name'] ?? null,
            'birth_year' => isset($data['id_birth_year']) ? (int) $data['id_birth_year'] : null,
            'city' => $data['id_city'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $request->user()->update([
            ...collect($data)->except(['id_first_name', 'id_last_name', 'id_birth_year', 'id_city'])->all(),
            'quiet_bypass_critical' => $request->boolean('quiet_bypass_critical'),
            'marketing_opt_in' => $request->boolean('marketing_opt_in'),
            'identity_profile' => $identity ?: null,
        ]);
        $log->record($request->user(), 'preferences_updated');
        app()->setLocale($data['locale']);

        return back()->with('status', __('Préférences enregistrées.'));
    }

    public function theme(Request $request): JsonResponse
    {
        $data = $request->validate(['theme' => ['required', Rule::in(['light', 'dark', 'system'])]]);
        $request->user()->update(['theme' => $data['theme']]);

        return response()->json(['ok' => true]);
    }

    /** Language switch for visitors (stored in the session only). */
    public function locale(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::SUPPORTED, true), 404);
        $request->session()->put('locale', $locale);
        $request->user()?->update(['locale' => $locale]);

        return back();
    }
}
