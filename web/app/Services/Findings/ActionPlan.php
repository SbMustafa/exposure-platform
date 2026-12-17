<?php

namespace App\Services\Findings;

use App\Contracts\AssetOwner;
use App\Models\Finding;
use Illuminate\Support\Collection;

/** The findings to-do list: severity first, then quick wins first. */
final class ActionPlan
{
    public function __construct(private readonly Playbooks $playbooks) {}

    /** @return Collection<int, Finding> */
    public function ordered(AssetOwner $owner): Collection
    {
        return $owner->findings()->open()->with('asset')->get()
            ->sortBy(fn (Finding $f) => [
                -$f->severity->rank(),
                $this->playbooks->minutesFor($f),
                $f->first_seen_at->timestamp,
            ])
            ->values();
    }

    public function nextAfter(AssetOwner $owner, ?Finding $current = null): ?Finding
    {
        $list = $this->ordered($owner);

        if ($current === null) {
            return $list->first();
        }

        $index = $list->search(fn (Finding $f) => $f->is($current));

        return $index === false ? $list->first() : $list->get($index + 1);
    }
}
