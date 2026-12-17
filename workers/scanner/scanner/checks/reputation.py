"""Blocklists: Spamhaus DBL for the domain, ZEN for its mail servers' IPs. Passive (DNS queries)."""
from __future__ import annotations

import dns.exception
import dns.resolver

from ..net import is_public_ip, resolver

# Answers meaning "query refused" (e.g. public resolver), not "listed".
SPAMHAUS_ERRORS = {"127.255.255.252", "127.255.255.254", "127.255.255.255"}


def dnsbl(name: str) -> str:
    try:
        answer = resolver().resolve(name, "A")
    except dns.resolver.NXDOMAIN:
        return "clean"
    except (dns.resolver.NoAnswer, dns.resolver.NoNameservers, dns.exception.Timeout):
        return "unknown"
    codes = {a.address for a in answer}
    return "unknown" if codes & SPAMHAUS_ERRORS else "listed"


def check(domain: str, mx_ips: list[str]) -> dict:
    ips = [ip for ip in dict.fromkeys(mx_ips) if is_public_ip(ip) and ":" not in ip][:10]
    return {
        "domain_dbl": dnsbl(f"{domain}.dbl.spamhaus.org"),
        "mx_ips": {ip: dnsbl(".".join(reversed(ip.split("."))) + ".zen.spamhaus.org") for ip in ips},
    }
