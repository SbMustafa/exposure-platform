"""Worker loop: take a job from the scanner queue, run the requested checks, push the results back.

Isolation: this process has no access to the platform database or main Redis. It only sees its own
queue, keeps nothing between jobs, and talks to public internet addresses only.
"""
from __future__ import annotations

import json
import logging
import os
import re
import signal
import time
from concurrent.futures import ThreadPoolExecutor, TimeoutError as FutureTimeout

import redis

from .checks import broker, dnssec, expiry, footprint, mail_security, reputation, services, subdomains, tls, typosquat, web
from .net import BlockedAddress, is_public_ip, resolver

log = logging.getLogger("scanner")
JOBS = "scanner:jobs"
RESULTS = "scanner:results"
DOMAIN_RE = re.compile(r"^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$")

PASSIVE = {"email", "dnssec", "expiry", "subdomains", "services", "typosquat", "reputation"}
LIGHT = {"tls", "http"}
TIME_BUDGET = {"subdomains": 120, "typosquat": 150, "services": 90}
_running = True


def apex_ips(domain: str) -> list[str]:
    ips = []
    for name in (domain, f"www.{domain}"):
        try:
            ips += [a.address for a in resolver().resolve(name, "A")]
        except Exception:  # noqa: BLE001 - a missing record is a normal answer here
            pass
    return [ip for ip in ips if is_public_ip(ip)]


def mx_ips(mx_hosts: list[str]) -> list[str]:
    ips = []
    for host in mx_hosts[:5]:
        try:
            ips += [a.address for a in resolver().resolve(host, "A")]
        except Exception:  # noqa: BLE001
            pass
    return ips


def web_host(domain: str) -> str:
    for host in (domain, f"www.{domain}"):
        try:
            resolver().resolve(host, "A")
            return host
        except Exception:  # noqa: BLE001
            continue
    return domain


def run_footprint_job(job: dict) -> dict:
    """Public-profile lookups for a username the platform has verified."""
    if not job.get("verified"):
        raise ValueError("username not verified")
    username = str(job.get("username", ""))
    return {"kind": "footprint", "username": username, "checks": ["footprint"], "results": {"footprint": footprint.check(username)}, "errors": {}}


def run_broker_job(job: dict) -> dict:
    """People-search lookups for the platform's own user, by their verified identity."""
    if not job.get("verified"):
        raise ValueError("identity not verified")
    identity = job.get("identity") or {}
    targets = [t for t in (job.get("targets") or []) if isinstance(t, dict)]
    return {"kind": "broker", "checks": ["broker"], "results": {"broker": broker.check(identity, targets)}, "errors": {}}


def run_job(job: dict) -> dict:
    if job.get("kind") == "footprint":
        return run_footprint_job(job)
    if job.get("kind") == "broker":
        return run_broker_job(job)

    domain = str(job.get("domain", "")).lower().rstrip(".")
    if not DOMAIN_RE.match(domain):
        raise ValueError("invalid domain")
    checks = [c for c in job.get("checks", []) if c in PASSIVE | LIGHT]
    # Light checks touch the target: only allowed when the platform says the domain is verified.
    if not job.get("verified"):
        checks = [c for c in checks if c in PASSIVE]

    results: dict = {}
    errors: dict = {}

    def guarded(name, fn, *args):
        try:
            results[name] = fn(*args)
        except BlockedAddress as e:
            errors[name] = f"blocked: {e}"
        except Exception as e:  # noqa: BLE001 - one failing check must not lose the others
            log.warning("check %s failed for job %s: %s", name, job.get("id"), type(e).__name__)
            errors[name] = type(e).__name__

    host = web_host(domain)
    with ThreadPoolExecutor(max_workers=6) as pool:
        futures = {}
        if "email" in checks: futures["email"] = pool.submit(guarded, "email", mail_security.check, domain)
        if "dnssec" in checks: futures["dnssec"] = pool.submit(guarded, "dnssec", dnssec.check, domain)
        if "expiry" in checks: futures["expiry"] = pool.submit(guarded, "expiry", expiry.check, domain)
        if "subdomains" in checks: futures["subdomains"] = pool.submit(guarded, "subdomains", subdomains.check, domain)
        if "typosquat" in checks: futures["typosquat"] = pool.submit(guarded, "typosquat", typosquat.check, domain)
        if "tls" in checks: futures["tls"] = pool.submit(guarded, "tls", tls.check, host)
        if "http" in checks: futures["http"] = pool.submit(guarded, "http", web.check, host)
        for name, f in futures.items():
            try:
                f.result(timeout=TIME_BUDGET.get(name, 60))
            except FutureTimeout:
                errors[name] = "timeout"

    # Checks that depend on earlier results.
    if "services" in checks:
        ips = apex_ips(domain) + [ip for s in results.get("subdomains", {}).get("subdomains", []) for ip in s.get("ips", [])]
        guarded("services", services.check, ips)
    if "reputation" in checks:
        guarded("reputation", reputation.check, domain, mx_ips(results.get("email", {}).get("mx", [])))

    return {"domain": domain, "checks": checks, "results": results, "errors": errors}


def stop(*_):
    global _running
    _running = False


def main() -> None:
    logging.basicConfig(level=os.environ.get("LOG_LEVEL", "INFO"), format="%(asctime)s %(levelname)s %(message)s")
    signal.signal(signal.SIGTERM, stop)
    signal.signal(signal.SIGINT, stop)
    r = redis.Redis(
        host=os.environ.get("SCANNER_REDIS_HOST", "scanner-redis"),
        port=int(os.environ.get("SCANNER_REDIS_PORT", "6379")),
        password=os.environ["SCANNER_REDIS_PASSWORD"],
        decode_responses=True,
        socket_timeout=30,
    )
    log.info("scanner worker started")
    while _running:
        item = r.blpop([JOBS], timeout=5)
        if not item:
            continue
        started = time.monotonic()
        job: dict = {}
        try:
            job = json.loads(item[1])
            payload = run_job(job)
            payload["status"] = "completed"
        except Exception as e:  # noqa: BLE001
            job = job if isinstance(job, dict) else {}
            payload = {"status": "failed", "error": type(e).__name__}
        payload["id"] = job.get("id")
        payload["duration_ms"] = int((time.monotonic() - started) * 1000)
        r.rpush(RESULTS, json.dumps(payload))
        log.info("job %s done in %sms (%s)", payload["id"], payload["duration_ms"], payload["status"])


if __name__ == "__main__":
    main()
