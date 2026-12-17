<?php

namespace App\Services\Domain;

/** Thin wrapper around the system resolver, so tests can fake DNS. */
class DnsResolver
{
    /** @return list<string> */
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT) ?: [];

        return array_values(array_map(fn (array $r) => (string) ($r['txt'] ?? implode('', $r['entries'] ?? [])), $records));
    }

    /** @return list<string> */
    public function ipv4(string $name): array
    {
        $records = @dns_get_record($name, DNS_A) ?: [];

        return array_values(array_map(fn (array $r) => (string) $r['ip'], $records));
    }
}
