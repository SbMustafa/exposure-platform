<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A person or an organization: whoever owns assets, findings, scans and a score. */
interface AssetOwner
{
    public function assets(): HasMany;

    public function findings(): HasMany;

    public function scans(): HasMany;

    public function scoreSnapshots(): HasMany;

    public function latestScore(): HasOne;

    /** Foreign key values for records owned by this owner. */
    public function ownerKeys(): array;
}
