<?php

namespace App\Http\Controllers;

use App\Enums\AssetType;
use App\Models\Asset;
use App\Services\Password\LeakedPasswordSource;
use App\Services\SecurityLog;
use App\Support\LookupHash;
use App\Support\PasswordMask;
use App\Support\Workspace;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Clear-text leaked passwords. Restricted to a super-admin, and only for the address of their own
 * account (never another user's). Fetched on demand, shown once on explicit action, never stored.
 */
class LeakedPasswordController extends Controller
{
    public function index(Asset $asset, Workspace $ws, LeakedPasswordSource $source): View|Response
    {
        $this->guard($ws, $asset);

        return $this->render($asset, $source, revealed: false);
    }

    public function reveal(Asset $asset, Workspace $ws, LeakedPasswordSource $source, SecurityLog $log): View|Response
    {
        $this->guard($ws, $asset);
        $count = count($source->forEmail($asset->value));
        // The passwords themselves are never logged, only that a reveal happened and how many.
        $log->record($ws->user, 'password_revealed', ['email' => $asset->display_value, 'count' => $count]);

        return $this->render($asset, $source, revealed: true);
    }

    private function render(Asset $asset, LeakedPasswordSource $source, bool $revealed): Response
    {
        $entries = collect($source->forEmail($asset->value))->map(fn (array $e) => [
            'display' => $revealed ? $e['password'] : PasswordMask::mask($e['password']),
            'source' => $e['source'],
            'last_seen' => $e['last_seen'],
        ]);

        return response()->view('assets.passwords', [
            'asset' => $asset,
            'entries' => $entries,
            'revealed' => $revealed,
            'simulated' => $source->isSimulated(),
        ])->withHeaders(['Cache-Control' => 'no-store, no-cache, must-revalidate', 'X-Robots-Tag' => 'noindex']);
    }

    private function guard(Workspace $ws, Asset $asset): void
    {
        // Super-admin only; the back-office is invisible to everyone else, so 404 not 403.
        abort_unless($ws->user->isSuperAdmin(), 404);
        abort_unless(! $ws->isOrganization() && $asset->type === AssetType::Email && $ws->owns($asset), 404);
        // Ownership must be real: never another person's passwords.
        abort_unless(self::isEligible($ws, $asset), 403);
    }

    /**
     * Whose passwords a super-admin may reveal: their account email always; any address verified by a
     * real email link (safe in production); and, in local development only, any address they added
     * (the operator's own sandbox).
     */
    public static function isEligible(Workspace $ws, Asset $asset): bool
    {
        if (! $ws->user->isSuperAdmin() || $ws->isOrganization() || $asset->type !== AssetType::Email
            || ! $ws->owns($asset) || ! $ws->user->hasVerifiedEmail()) {
            return false;
        }

        return $asset->value_hash === LookupHash::email($ws->user->email)
            || $asset->verification_method === 'email_link'
            || app()->isLocal();
    }
}
