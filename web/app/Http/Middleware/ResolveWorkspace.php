<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Picks the current workspace from the session, checking membership on every request. */
class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $workspace = null;
        $orgId = $request->session()->get(Workspace::SESSION_KEY);
        if ($orgId) {
            $org = Organization::find($orgId);
            $workspace = $org ? Workspace::forOrganization($user, $org) : null;
            if ($workspace === null) {
                $request->session()->forget(Workspace::SESSION_KEY); // removed from the org meanwhile
            }
        }
        $workspace ??= Workspace::personal($user);

        app()->instance(Workspace::class, $workspace);
        View::share('workspace', $workspace);

        return $next($request);
    }
}
