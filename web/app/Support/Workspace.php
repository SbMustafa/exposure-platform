<?php

namespace App\Support;

use App\Contracts\AssetOwner;
use App\Enums\OrgRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Where the user is working right now: their personal space, or one organization with a given role.
 * Every page reads and writes through it, so personal and company data never mix.
 */
final class Workspace
{
    public const SESSION_KEY = 'workspace';

    /** Abilities that only make sense inside an organization. */
    private const ORG_ONLY = ['manage_members', 'view_audit_log', 'delete_organization', 'authorize_active_scans'];

    public function __construct(
        public readonly User $user,
        public readonly ?Organization $organization = null,
        public readonly ?OrgRole $role = null,
    ) {}

    public static function personal(User $user): self
    {
        return new self($user);
    }

    public static function forOrganization(User $user, Organization $org): ?self
    {
        $role = $org->roleOf($user);

        return $role ? new self($user, $org, $role) : null;
    }

    public function owner(): AssetOwner
    {
        return $this->organization ?? $this->user;
    }

    public function isOrganization(): bool
    {
        return $this->organization !== null;
    }

    public function can(string $ability): bool
    {
        if ($this->organization === null) {
            return ! in_array($ability, self::ORG_ONLY, true);
        }

        return $this->role->can($ability);
    }

    public function authorize(string $ability): void
    {
        abort_unless($this->can($ability), 403);
    }

    /** Does this record (asset, finding, scan) belong to this workspace? */
    public function owns(Model $model): bool
    {
        if ($this->organization) {
            return (int) $model->organization_id === $this->organization->id;
        }

        return $model->organization_id === null && (int) $model->user_id === $this->user->id;
    }

    /** The workspace a record belongs to, if the user may enter it (used by links in alert emails). */
    public static function of(User $user, Model $model): ?self
    {
        if ($model->organization_id) {
            $org = Organization::find($model->organization_id);

            return $org ? self::forOrganization($user, $org) : null;
        }

        return (int) $model->user_id === $user->id ? self::personal($user) : null;
    }

    public function key(): string
    {
        return $this->organization ? 'org:'.$this->organization->id : 'personal';
    }
}
