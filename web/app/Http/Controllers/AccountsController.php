<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Services\Footprint\FootprintProcessor;
use App\Support\Workspace;
use Illuminate\View\View;

/**
 * Account cleanup: the services where the person has (or had) an account, found by public-profile
 * lookups on their verified usernames and by the breaches their addresses appear in.
 */
class AccountsController extends Controller
{
    public const CATEGORIES = ['professional', 'social', 'forums', 'gaming', 'media', 'shopping', 'dating', 'health', 'other'];

    public function index(Workspace $ws): View
    {
        $ws->authorize('view_findings');
        $owner = $ws->owner();

        $accounts = $owner->findings()->with('asset')->where('module', FootprintProcessor::MODULE)->get()
            // Private-life categories are for the person only, never in a shared (company) view.
            ->reject(fn (Finding $f) => $ws->isOrganization() && in_array($f->evidence['category'] ?? '', FootprintProcessor::PRIVATE_CATEGORIES, true))
            ->sortBy(fn (Finding $f) => [$f->status->isOpen() ? 0 : 1, $f->evidence['site'] ?? ''])
            ->groupBy(fn (Finding $f) => $f->evidence['category'] ?? 'other');

        // A breach means the address had an account on that service.
        $fromBreaches = $owner->findings()->with('asset')->where('module', 'breach')->whereIn('type', ['breach_password', 'breach_no_password'])->get()
            ->map(fn (Finding $f) => [
                'finding' => $f,
                'service' => $f->evidence['title'] ?? $f->evidence['breach'] ?? '?',
                'domain' => $f->evidence['domain'] ?? null,
                'address' => $f->asset?->display_value,
            ])->sortBy('service')->values();

        return view('accounts.index', [
            'accounts' => collect(self::CATEGORIES)->mapWithKeys(fn ($c) => [$c => $accounts->get($c, collect())])->filter->isNotEmpty(),
            'fromBreaches' => $fromBreaches,
            'usernames' => $owner->assets()->where('type', 'username')->get(),
            'openCount' => $accounts->flatten()->filter(fn (Finding $f) => $f->status->isOpen())->count(),
        ]);
    }
}
