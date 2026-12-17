"""Exposed services and known vulnerabilities from Shodan InternetDB (free, passive: third-party data only),
prioritised with the CISA KEV catalog (actively exploited) and FIRST EPSS (exploitation probability)."""
from __future__ import annotations

import time
from concurrent.futures import ThreadPoolExecutor

from ..net import get_json, is_public_ip

MAX_IPS = 40
_kev_cache: dict = {"at": 0.0, "ids": set()}


def internetdb(ip: str) -> dict | None:
    data = get_json(f"https://internetdb.shodan.io/{ip}", timeout=10.0)
    if not data:
        return None
    return {
        "ip": ip,
        "ports": sorted(int(p) for p in data.get("ports", [])),
        "cpes": data.get("cpes", [])[:50],
        "vulns": sorted(data.get("vulns", []))[:200],
        "tags": data.get("tags", []),
        "hostnames": data.get("hostnames", [])[:20],
    }


def kev_ids() -> set[str]:
    # Public feed, kept in memory for 12 hours (no customer data involved).
    if time.time() - _kev_cache["at"] > 12 * 3600:
        data = get_json("https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json", timeout=30.0) or {}
        _kev_cache["ids"] = {v["cveID"] for v in data.get("vulnerabilities", []) if "cveID" in v}
        _kev_cache["at"] = time.time()
    return _kev_cache["ids"]


def epss_scores(cves: list[str]) -> dict[str, float]:
    scores: dict[str, float] = {}
    for i in range(0, len(cves), 100):
        batch = cves[i:i + 100]
        data = get_json("https://api.first.org/data/v1/epss", params={"cve": ",".join(batch)}, timeout=20.0) or {}
        for row in data.get("data", []):
            scores[row["cve"]] = float(row.get("epss", 0))
    return scores


def check(ips: list[str]) -> dict:
    ips = [ip for ip in dict.fromkeys(ips) if is_public_ip(ip)][:MAX_IPS]
    with ThreadPoolExecutor(max_workers=8) as pool:
        hosts = [h for h in pool.map(internetdb, ips) if h]

    # CDN / shared hosting IPs are not the customer's servers: ignore their CVEs.
    cves = sorted({c for h in hosts if "cdn" not in h["tags"] for c in h["vulns"]})
    kev = kev_ids() if cves else set()
    epss = epss_scores(cves) if cves else {}

    return {
        "hosts": hosts,
        "cves": [{"id": c, "kev": c in kev, "epss": epss.get(c)} for c in cves],
    }
