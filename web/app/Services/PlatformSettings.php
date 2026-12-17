<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Instant switches set from the back-office (cached 60 s). Modules are on unless switched off. */
final class PlatformSettings
{
    public const MODULES = ['breach', 'stealer', 'domain', 'footprint', 'free_scan'];

    public function moduleEnabled(string $module): bool
    {
        return $this->get("module.{$module}", '1') === '1';
    }

    public function get(string $key, string $default): string
    {
        return Cache::remember("platform-setting:{$key}", 60, fn () => DB::table('platform_settings')->where('key', $key)->value('value') ?? $default);
    }

    public function set(string $key, string $value): void
    {
        DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        Cache::forget("platform-setting:{$key}");
    }

    public function isDomainBlocked(string $domain): bool
    {
        $parts = explode('.', $domain);
        $candidates = [];
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $candidates[] = implode('.', array_slice($parts, $i));
        }

        return DB::table('blocked_domains')->whereIn('domain', $candidates)->exists();
    }
}
