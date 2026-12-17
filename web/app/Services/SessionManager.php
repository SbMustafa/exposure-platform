<?php

namespace App\Services;

use App\Models\User;
use App\Support\DeviceLabel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Active sessions of a user (database session driver). */
final class SessionManager
{
    /** @return Collection<int, object{id: string, device: string, ip: ?string, last_activity: Carbon, current: bool}> */
    public function list(User $user): Collection
    {
        $current = session()->getId();

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => (object) [
                // Never expose the raw session id to the page: it is a bearer credential.
                'id' => hash('sha256', $s->id),
                'device' => DeviceLabel::from($s->user_agent),
                'ip' => $s->ip_address,
                'last_activity' => Carbon::createFromTimestamp($s->last_activity),
                'current' => hash_equals($s->id, $current),
            ]);
    }

    public function revoke(User $user, string $publicId): bool
    {
        $id = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->pluck('id')
            ->first(fn (string $id) => hash_equals(hash('sha256', $id), $publicId));

        if ($id === null || $id === session()->getId()) {
            return false;
        }

        return DB::table(config('session.table', 'sessions'))->where('id', $id)->delete() > 0;
    }

    public function revokeOthers(User $user): int
    {
        $this->cycleRememberToken($user);

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('id', '!=', session()->getId())
            ->delete();
    }

    public function revokeAll(User $user): int
    {
        $this->cycleRememberToken($user);

        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
    }

    /** "Remember me" cookies stop working when the token changes. */
    private function cycleRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
