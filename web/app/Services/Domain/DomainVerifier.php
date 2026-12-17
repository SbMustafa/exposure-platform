<?php

namespace App\Services\Domain;

use App\Models\Asset;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proof that the account controls a domain: a DNS TXT record, a file under /.well-known/,
 * or a link sent to admin@, postmaster@ or webmaster@ of the domain.
 */
class DomainVerifier
{
    public const TXT_PREFIX = 'exposure-verification=';

    public const FILE_PATH = '/.well-known/exposure-verification.txt';

    public const MAILBOXES = ['admin', 'postmaster', 'webmaster'];

    public function __construct(private readonly DnsResolver $dns, private readonly SafeHttp $http) {}

    public static function newToken(): string
    {
        return Str::lower(Str::random(32));
    }

    public function txtValue(Asset $asset): string
    {
        return self::TXT_PREFIX.$asset->verification_token;
    }

    public function checkDns(Asset $asset): bool
    {
        return in_array($this->txtValue($asset), array_map('trim', $this->dns->txt($asset->value)), true);
    }

    public function checkFile(Asset $asset): bool
    {
        try {
            $body = $this->http->getBody($asset->value, self::FILE_PATH);
        } catch (Throwable) {
            return false;
        }

        return $body !== null && hash_equals($asset->verification_token, trim($body));
    }

    /** Re-check of an existing proof (DNS or file). Email proofs are re-checked by re-sending a link. */
    public function stillValid(Asset $asset): bool
    {
        return match ($asset->verification_method) {
            'dns' => $this->checkDns($asset),
            'file' => $this->checkFile($asset),
            default => true,
        };
    }
}
