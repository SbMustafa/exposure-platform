<?php

namespace App\Services\Breach;

use RuntimeException;

final class ProviderRateLimited extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct("Provider rate limit hit, retry after {$retryAfter}s.");
    }
}
