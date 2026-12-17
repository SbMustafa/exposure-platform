# Exposure Monitoring Platform

Spec: `Exposure Monitoring Platform — Full Functional Spec.pdf` (root). Building phase by phase; phase 1 = identity (email breaches), findings, score, wizard, free scan.

## Run everything through Docker (no PHP on the host)

- Start: `docker compose up -d` (app on http://localhost:8090, Mailpit on http://localhost:8025)
- Artisan / Composer / tests: `docker compose exec -T app php artisan …`, `docker compose exec -T app composer …`, `docker compose exec -T app php artisan test`
- Front: `cd web && npm run build` (strict CSP: no Vite dev server needed)
- Secrets: root `.env` (compose: DB/Redis passwords) and `web/.env` (Laravel). Never commit them.

## Domain scanner (phase 2)

- `workers/scanner/` (Python): isolated container, only network = `scanner` (+ internet). Talks to `scanner-redis` only (list `scanner:jobs` in, `scanner:results` out). No DB/app access — keep it that way (never put it on `backend`).
- Laravel side: `ScannerQueue` pushes, `scanner:collect` (service `scanner-collector`) pops → `ProcessScannerResult` → `DomainScanProcessor` (findings via `DomainModule`, snapshot, score, alerts). Teaser ids are `free:<uuid>`.
- Light checks (tls, http) only for verified domains; the worker also refuses them when `verified=false`. All HTTP from the worker/app to customer hosts goes through SSRF guards (public IPs only).
- Python tests: `docker compose run --rm --no-deps -T --entrypoint "" scanner python -m pytest -q -p no:cacheprovider tests`
- Dev only: `php artisan assets:force-verify {id}` (refuses outside local).
- Don't run `optimize:clear` on the running stack: it flushes the Redis cache (teasers, rate limits). Use `config:clear` / `view:clear`.

## Rules that must never break

- Rule zero: only `verified` assets are scanned (`ScanLauncher`, re-checked inside `ScanAsset`).
  Exception decided by the user (2026-12-01): personal emails and usernames need no proof, only an attestation checkbox (logged) + max 10 additions/month each (`AssetController::EMAIL_ADDS_PER_MONTH`, `USERNAME_ADDS_PER_MONTH`). Domains still need a real proof. This deviates from the spec's hard limit 1.
- Free scan results go only to the scanned inbox; nothing is shown on the page or stored besides a hash.
- Personal values are encrypted (`encrypted` casts) and looked up via `LookupHash` (HMAC, own key).
- Strict CSP with nonce (`SecurityHeaders`): no inline scripts/styles/handlers, no `unsafe-*`.
- Ownership checks return 404, never 403, for other users' resources.
- Alert emails never contain the exposed data.
- Breach source via `BREACH_PROVIDER` (`config/providers.php`): `leakcheck` (free public API, REAL — default now, breach names+dates+global data types, never passwords), `hibp` (paid key), or `fake` (demo). The LeakCheck free API gives data types only globally → each breach is a Low "presence" finding + one aggregate `exposed_data` finding carrying the real data types & severity. Stealer via `STEALER_PROVIDER=hudsonrock` (real, free). Domain scan & username footprint are already real. Tests force `fake` providers (phpunit.xml) — never hit the network. Demo banner reads `$demoMode` (shared view var = `BreachSource::isSimulated()`), not the old `providers.hibp.fake`.
- Clear-text leaked passwords: super_admin + own account email only (`LeakedPasswordController`); never stored; see spec hard limit 3 deviation (2026-12-02).
