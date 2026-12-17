"""Subdomains from certificate transparency (crt.sh), resolved, with dangling-CNAME / takeover detection. Passive."""
from __future__ import annotations

import time
from concurrent.futures import ThreadPoolExecutor

import dns.exception
import dns.resolver

from ..net import get_json, is_public_ip, resolver

MAX_SUBDOMAINS = 300

# Services where a CNAME to a deleted resource can be claimed by anyone (subdomain takeover).
TAKEOVER_SUFFIXES = (
    "github.io", "herokuapp.com", "herokudns.com", "s3.amazonaws.com", "elasticbeanstalk.com",
    "cloudfront.net", "azurewebsites.net", "cloudapp.net", "cloudapp.azure.com", "trafficmanager.net",
    "blob.core.windows.net", "azureedge.net", "azure-api.net", "azurefd.net", "netlify.app", "netlify.com",
    "surge.sh", "bitbucket.io", "ghost.io", "myshopify.com", "pantheonsite.io", "readthedocs.io", "wpengine.com",
    "zendesk.com", "helpscoutdocs.com", "unbouncepages.com", "fly.dev", "vercel.app", "webflow.io",
    "statuspage.io", "tumblr.com", "wordpress.com", "firebaseapp.com", "web.app", "agilecrm.com",
    "cargocollective.com", "feedpress.me", "freshdesk.com", "intercom.help", "launchrock.com", "teamwork.com",
    "uservoice.com", "smartjobboard.com", "strikinglydns.com", "tilda.ws",
)


def _clean(domain: str, raw_names) -> set[str]:
    names = set()
    for name in raw_names:
        name = str(name).lower().strip().lstrip("*.").rstrip(".")
        if name.endswith("." + domain) and all(c.isalnum() or c in "-." for c in name):
            names.add(name)
    return names


def from_crtsh(domain: str) -> set[str]:
    data = get_json("https://crt.sh/", params={"q": f"%.{domain}", "output": "json"}, timeout=45.0) or []
    return _clean(domain, (n for e in data for n in str(e.get("name_value", "")).splitlines()))


def from_certspotter(domain: str) -> set[str]:
    data = get_json(
        "https://api.certspotter.com/v1/issuances",
        params={"domain": domain, "include_subdomains": "true", "expand": "dns_names"},
        timeout=30.0,
    ) or []
    return _clean(domain, (n for e in data for n in e.get("dns_names", [])))


def from_ct_logs(domain: str) -> tuple[list[str], str]:
    """crt.sh is often overloaded: retry it, then fall back to Cert Spotter."""
    for attempt in range(3):
        try:
            return sorted(from_crtsh(domain))[:MAX_SUBDOMAINS], "crt.sh"
        except Exception:  # noqa: BLE001
            time.sleep(2 * (attempt + 1))
    return sorted(from_certspotter(domain))[:MAX_SUBDOMAINS], "certspotter"


def matches_takeover_service(target: str) -> bool:
    return "s3-website" in target or any(target == s or target.endswith("." + s) for s in TAKEOVER_SUFFIXES)


def resolve_one(name: str) -> dict:
    r = resolver()
    result = {"name": name, "cname": None, "ips": [], "status": "ok"}
    try:
        cname = r.resolve(name, "CNAME")
        result["cname"] = str(cname[0].target).rstrip(".").lower()
    except (dns.resolver.NoAnswer, dns.resolver.NXDOMAIN, dns.resolver.NoNameservers, dns.exception.Timeout):
        pass
    try:
        answer = r.resolve(name, "A")
        result["ips"] = sorted({a.address for a in answer})
    except dns.resolver.NXDOMAIN:
        result["status"] = "nxdomain"
    except (dns.resolver.NoAnswer, dns.resolver.NoNameservers, dns.exception.Timeout):
        result["status"] = "noanswer"

    # A CNAME whose target does not exist is "dangling"; if it points to a claimable service, it is a takeover risk.
    if result["cname"] and result["status"] == "nxdomain":
        result["dangling"] = True
        result["takeover"] = matches_takeover_service(result["cname"])
    result["ips"] = [ip for ip in result["ips"] if is_public_ip(ip)]
    return result


def check(domain: str) -> dict:
    names, source = from_ct_logs(domain)
    with ThreadPoolExecutor(max_workers=20) as pool:
        resolved = list(pool.map(resolve_one, names))
    return {"subdomains": resolved, "source": source}
