"""DNSSEC: is there a DS record for the domain at its parent zone? Passive."""
import dns.exception
import dns.resolver

from ..net import resolver


def check(domain: str) -> dict:
    try:
        resolver().resolve(domain, "DS")
        return {"signed": True}
    except (dns.resolver.NXDOMAIN, dns.resolver.NoAnswer):
        return {"signed": False}
    except (dns.resolver.NoNameservers, dns.exception.Timeout):
        return {"signed": None}
