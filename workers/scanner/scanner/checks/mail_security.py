"""Email security: SPF, DMARC, DKIM (common selectors), MTA-STS, TLS-RPT. Passive (DNS only)."""
from __future__ import annotations

import re
import secrets

import dns.exception
import dns.resolver

from ..net import resolver

DKIM_SELECTORS = [
    "default", "google", "selector1", "selector2", "k1", "k2", "s1", "s2", "mail", "dkim", "smtp",
    "mandrill", "mailjet", "sendgrid", "sib", "brevo", "ovh", "mxvault", "protonmail", "zoho", "amazonses",
]


def txt_records(name: str) -> list[str]:
    try:
        answer = resolver().resolve(name, "TXT")
    except (dns.resolver.NXDOMAIN, dns.resolver.NoAnswer, dns.resolver.NoNameservers, dns.exception.Timeout):
        return []
    return [b"".join(r.strings).decode("utf-8", "replace") for r in answer]


def parse_spf(record: str) -> dict:
    terms = record.split()[1:]
    all_qualifier = None
    lookups = 0
    includes = []
    redirect = None
    for term in terms:
        t = term.lower()
        qualifier = t[0] if t[0] in "+-~?" else "+"
        mech = t[1:] if t[0] in "+-~?" else t
        if mech == "all":
            all_qualifier = qualifier
        name = re.split(r"[:=/]", mech, maxsplit=1)[0]
        if name in ("include", "a", "mx", "ptr", "exists", "redirect"):
            lookups += 1
        if name == "include":
            includes.append(mech.split(":", 1)[1] if ":" in mech else "")
        if name == "redirect":
            redirect = mech.split("=", 1)[1] if "=" in mech else None
    # With redirect=, the policy (including "all") is the target's.
    return {"record": record, "all": all_qualifier, "lookups": lookups, "includes": includes, "redirect": redirect}


def parse_dmarc(record: str) -> dict:
    tags = {}
    for part in record.split(";"):
        if "=" in part:
            k, v = part.split("=", 1)
            tags[k.strip().lower()] = v.strip()
    return {
        "record": record,
        "p": tags.get("p", "").lower() or None,
        "sp": tags.get("sp", "").lower() or None,
        "pct": int(tags["pct"]) if tags.get("pct", "").isdigit() else 100,
        "rua": tags.get("rua"),
    }


def mx_hosts(domain: str) -> list[str]:
    try:
        answer = resolver().resolve(domain, "MX")
    except (dns.resolver.NXDOMAIN, dns.resolver.NoAnswer, dns.resolver.NoNameservers, dns.exception.Timeout):
        return []
    hosts = sorted((r.preference, str(r.exchange).rstrip(".")) for r in answer)
    # "Null MX" (RFC 7505): the domain explicitly receives no mail.
    return [h for _, h in hosts if h not in ("", ".")]


DKIM_KEY = re.compile(r"(?:^|;)\s*p=([A-Za-z0-9+/=]{40,})")


def has_dkim_key(name: str) -> bool:
    """A real public key, not an empty "p=" (revoked) record."""
    return any(DKIM_KEY.search(r) for r in txt_records(name))


def dkim_selectors(domain: str) -> tuple[list[str], bool]:
    # A wildcard answers every selector: then the per-selector result means nothing.
    wildcard = has_dkim_key(f"{secrets.token_hex(8)}._domainkey.{domain}")
    if wildcard:
        return [], True
    return [s for s in DKIM_SELECTORS if has_dkim_key(f"{s}._domainkey.{domain}")], False


def check(domain: str) -> dict:
    spf_records = [r for r in txt_records(domain) if r.lower().startswith("v=spf1")]
    dmarc_records = [r for r in txt_records(f"_dmarc.{domain}") if r.lower().startswith("v=dmarc1")]
    dkim_found, dkim_wildcard = dkim_selectors(domain)
    mta_sts = any(r.lower().startswith("v=stsv1") for r in txt_records(f"_mta-sts.{domain}"))
    tls_rpt = any(r.lower().startswith("v=tlsrptv1") for r in txt_records(f"_smtp._tls.{domain}"))

    return {
        "mx": mx_hosts(domain),
        "spf": parse_spf(spf_records[0]) if len(spf_records) == 1 else None,
        "spf_count": len(spf_records),
        "dmarc": parse_dmarc(dmarc_records[0]) if dmarc_records else None,
        "dkim_selectors": dkim_found,
        "dkim_wildcard": dkim_wildcard,
        "mta_sts": mta_sts,
        "tls_rpt": tls_rpt,
    }
