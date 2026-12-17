"""Lookalike domains (typosquatting), with dnstwist. Passive: only DNS lookups of the generated names."""
from __future__ import annotations

import dnstwist

MAX_RESULTS = 100


def check(domain: str) -> dict:
    results = dnstwist.run(
        domain=domain,
        registered=True,
        format="null",
        threads=32,
        mxcheck=False,
    )
    found = []
    for r in results:
        if r.get("fuzzer") == "*original" or r.get("domain") == domain:
            continue
        found.append({
            "domain": r.get("domain"),
            "fuzzer": r.get("fuzzer"),
            "has_mx": bool(r.get("dns_mx")),
            "has_a": bool(r.get("dns_a") or r.get("dns_aaaa")),
        })
    # Lookalikes able to send/receive email first: they are the phishing risk.
    found.sort(key=lambda x: (not x["has_mx"], x["domain"]))
    return {"lookalikes": found[:MAX_RESULTS], "total": len(found)}
