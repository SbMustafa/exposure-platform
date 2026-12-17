<?php

namespace App\Http\Controllers\Org;

use App\Enums\OrgRole;
use App\Http\Controllers\Controller;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitation as InvitationMail;
use App\Services\Audit;
use App\Support\LookupHash;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(private readonly Audit $audit) {}

    public function index(Workspace $ws): View
    {
        $this->guard($ws);

        return view('org.members', [
            'organization' => $ws->organization,
            'members' => $ws->organization->members()->orderBy('name')->get(),
            'invitations' => $ws->organization->invitations()->whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get(),
            'me' => $ws->user,
            'isOwner' => $ws->role === OrgRole::Owner,
        ]);
    }

    public function invite(Request $request, Workspace $ws): RedirectResponse
    {
        $this->guard($ws);
        $data = $request->validate([
            'email' => ['required', 'email:rfc,strict', 'max:254'],
            'role' => ['required', Rule::enum(OrgRole::class)->only(OrgRole::assignable())],
        ]);
        $email = LookupHash::normalizeEmail($data['email']);
        $org = $ws->organization;

        if ($org->members()->where('email', $email)->exists()) {
            return back()->withErrors(['email' => __('Cette personne fait déjà partie de l’organisation.')]);
        }
        abort_if($org->invitations()->where('created_at', '>', now()->subDay())->count() >= 50, 429);

        $token = Str::random(48);
        $invitation = $org->invitations()->create([
            'email' => $email, 'role' => $data['role'], 'token_hash' => hash('sha256', $token),
            'invited_by' => $ws->user->id, 'expires_at' => now()->addDays(7),
        ]);
        Notification::route('mail', $email)->notify((new InvitationMail($org->name, $ws->user->name, $token))->locale(app()->getLocale()));
        $this->audit->record($org, 'member.invited', $email, ['role' => $data['role']]);

        return back()->with('status', __('Invitation envoyée à :email.', ['email' => $email]));
    }

    public function revokeInvitation(OrganizationInvitation $invitation, Workspace $ws): RedirectResponse
    {
        $this->guard($ws);
        abort_unless($invitation->organization_id === $ws->organization->id, 404);
        $invitation->delete();
        $this->audit->record($ws->organization, 'member.invitation_revoked', $invitation->email);

        return back();
    }

    public function updateRole(Request $request, User $member, Workspace $ws): RedirectResponse
    {
        $this->guard($ws);
        $current = $ws->organization->roleOf($member) ?? abort(404);
        abort_if($current === OrgRole::Owner, 422, __('Le rôle du propriétaire change par transfert de propriété.'));
        $data = $request->validate(['role' => ['required', Rule::enum(OrgRole::class)->only(OrgRole::assignable())]]);

        $ws->organization->members()->updateExistingPivot($member->id, ['role' => $data['role']]);
        $this->audit->record($ws->organization, 'member.role_changed', $member->email, ['from' => $current->value, 'to' => $data['role']]);

        return back()->with('status', __('Rôle mis à jour.'));
    }

    public function remove(User $member, Workspace $ws): RedirectResponse
    {
        $this->guard($ws);
        $role = $ws->organization->roleOf($member) ?? abort(404);
        abort_if($role === OrgRole::Owner, 422, __('Le propriétaire ne peut pas être retiré.'));

        $ws->organization->members()->detach($member->id);
        $ws->organization->findings()->where('assignee_id', $member->id)->update(['assignee_id' => null]);
        $this->audit->record($ws->organization, 'member.removed', $member->email);

        return back()->with('status', __('Membre retiré.'));
    }

    /** Only the owner can hand the organization over, to an existing member. */
    public function transfer(Request $request, Workspace $ws): RedirectResponse
    {
        abort_unless($ws->isOrganization() && $ws->role === OrgRole::Owner, 403);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'password' => ['required', 'current_password']]);
        $newOwner = $ws->organization->members()->whereKey($data['user_id'])->firstOrFail();
        abort_if($newOwner->is($ws->user), 422);

        DB::transaction(function () use ($ws, $newOwner) {
            $ws->organization->members()->updateExistingPivot($newOwner->id, ['role' => OrgRole::Owner->value]);
            $ws->organization->members()->updateExistingPivot($ws->user->id, ['role' => OrgRole::Admin->value]);
        });
        $this->audit->record($ws->organization, 'organization.ownership_transferred', $newOwner->email);

        return back()->with('status', __('La propriété a été transférée à :name.', ['name' => $newOwner->name]));
    }

    public function leave(Request $request, Workspace $ws): RedirectResponse
    {
        abort_unless($ws->isOrganization(), 404);
        abort_if($ws->role === OrgRole::Owner, 422, __('Transférez d’abord la propriété à un autre membre.'));
        $this->audit->record($ws->organization, 'member.left', $ws->user->email);
        $ws->organization->members()->detach($ws->user->id);
        $request->session()->forget(Workspace::SESSION_KEY);

        return redirect()->route('dashboard');
    }

    /** Invitation link: the account must use the invited address. */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = OrganizationInvitation::where('token_hash', hash('sha256', $token))->first();
        abort_unless($invitation?->isUsable(), 404);

        $user = $request->user();
        if (! hash_equals($invitation->email, LookupHash::normalizeEmail($user->email))) {
            return redirect()->route('dashboard')->withErrors(['invitation' => __('Cette invitation a été envoyée à une autre adresse. Connectez-vous avec :email.', ['email' => $invitation->email])]);
        }

        DB::transaction(function () use ($invitation, $user) {
            $invitation->organization->members()->syncWithoutDetaching([$user->id => ['role' => $invitation->role->value]]);
            $invitation->update(['accepted_at' => now()]);
        });
        $this->audit->record($invitation->organization, 'member.joined', $user->email, ['role' => $invitation->role->value]);
        $request->session()->put(Workspace::SESSION_KEY, $invitation->organization_id);

        return redirect()->route('dashboard')->with('status', __('Bienvenue dans :org.', ['org' => $invitation->organization->name]));
    }

    private function guard(Workspace $ws): void
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('manage_members');
    }
}
