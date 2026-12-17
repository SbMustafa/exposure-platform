"""Network helpers with SSRF protection: the scanner only ever talks to public internet addresses."""
from __future__ import annotations

import ipaddress
import os
import socket
from urllib.parse import urljoin, urlsplit

import dns.resolver
import httpx

USER_AGENT = os.environ.get(
    "SCANNER_USER_AGENT",
    "ExposureMonitor/1.0 (+security scan of a verified domain; see the platform's scanner page)",
)
TIMEOUT = httpx.Timeout(10.0, connect=5.0)
MAX_BODY = 512 * 1024


class BlockedAddress(Exception):
    """Raised when a host resolves to a private, loopback or otherwise non-public address."""


def resolver() -> dns.resolver.Resolver:
    r = dns.resolver.Resolver()
    r.lifetime = 5.0
    r.timeout = 3.0
    return r


def is_public_ip(ip: str) -> bool:
    try:
        return ipaddress.ip_address(ip).is_global
    except ValueError:
        return False


def resolve_public(host: str) -> list[str]:
    """All addresses of host. Refuses the host if any of them is not public (anti-SSRF / rebinding)."""
    try:
        infos = socket.getaddrinfo(host, None, proto=socket.IPPROTO_TCP)
    except socket.gaierror as e:
        raise BlockedAddress(f"cannot resolve {host}") from e
    ips = sorted({info[4][0] for info in infos})
    if not ips or not all(is_public_ip(ip) for ip in ips):
        raise BlockedAddress(f"{host} resolves to a non-public address")
    return ips


def http_get(url: str, max_redirects: int = 5) -> tuple[httpx.Response, list[str]]:
    """GET with manual redirects, each hop checked against non-public addresses. Returns (response, chain)."""
    chain = []
    with httpx.Client(
        timeout=TIMEOUT,
        follow_redirects=False,
        headers={"User-Agent": USER_AGENT, "Accept": "text/html,*/*"},
        verify=True,
    ) as client:
        for _ in range(max_redirects + 1):
            host = urlsplit(url).hostname or ""
            resolve_public(host)
            chain.append(url)
            with client.stream("GET", url) as response:
                body = b""
                for chunk in response.iter_bytes():
                    body += chunk
                    if len(body) > MAX_BODY:
                        break
                response._content = body  # bounded body
            if response.is_redirect and "location" in response.headers:
                url = urljoin(url, response.headers["location"])
                continue
            return response, chain
    raise httpx.TooManyRedirects("too many redirects", request=None)


def get_json(url: str, params: dict | None = None, timeout: float = 15.0):
    """JSON from a fixed public API (crt.sh, InternetDB, RDAP, FIRST, CISA)."""
    with httpx.Client(timeout=timeout, headers={"User-Agent": USER_AGENT}, follow_redirects=True) as client:
        r = client.get(url, params=params)
        if r.status_code == 404:
            return None
        r.raise_for_status()
        return r.json()
