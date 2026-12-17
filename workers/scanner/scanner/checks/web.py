"""Security headers, cookies, HTTPS redirect and technology fingerprint. Light check: one page load (+ one http:// request)."""
from __future__ import annotations

import re
import time

import httpx

from ..net import get_json, http_get

SECURITY_HEADERS = ["strict-transport-security", "content-security-policy", "x-content-type-options", "referrer-policy", "permissions-policy"]
_wp_cache: dict = {"at": 0.0, "version": None}


def latest_wordpress() -> str | None:
    if time.time() - _wp_cache["at"] > 12 * 3600:
        data = get_json("https://api.wordpress.org/core/version-check/1.7/", timeout=10.0) or {}
        offers = data.get("offers") or []
        _wp_cache["version"] = offers[0].get("current") if offers else None
        _wp_cache["at"] = time.time()
    return _wp_cache["version"]


def parse_cookies(response: httpx.Response) -> list[dict]:
    cookies = []
    for raw in response.headers.get_list("set-cookie"):
        attrs = raw.lower()
        cookies.append({
            "name": raw.split("=", 1)[0].strip()[:100],
            "secure": "; secure" in attrs,
            "httponly": "; httponly" in attrs,
            "samesite": (re.search(r"samesite=(\w+)", attrs) or [None, None])[1],
        })
    return cookies


def fingerprint(response: httpx.Response) -> list[dict]:
    tech = []
    for header in ("server", "x-powered-by", "x-generator", "x-aspnet-version"):
        if header in response.headers:
            tech.append({"source": header, "value": response.headers[header][:100]})
    html = response.text[:200_000] if "html" in response.headers.get("content-type", "") else ""
    m = re.search(r'<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']{1,100})', html, re.I)
    if m:
        tech.append({"source": "meta-generator", "value": m.group(1)})
    return tech


def wordpress_status(tech: list[dict]) -> dict | None:
    for t in tech:
        m = re.match(r"wordpress\s+([\d.]+)", t["value"], re.I)
        if m:
            latest = latest_wordpress()
            return {"version": m.group(1), "latest": latest, "outdated": bool(latest and _ver(m.group(1)) < _ver(latest))}
    return None


def _ver(v: str) -> tuple:
    return tuple(int(x) for x in re.findall(r"\d+", v)[:3])


def check(host: str) -> dict:
    response, chain = http_get(f"https://{host}/")
    headers = {h: response.headers.get(h) for h in SECURITY_HEADERS}
    frame = response.headers.get("x-frame-options") or ("frame-ancestors" in (headers["content-security-policy"] or "") or None)

    https_redirect = None
    try:
        plain, plain_chain = http_get(f"http://{host}/")
        https_redirect = any(u.startswith("https://") for u in plain_chain[1:]) or str(plain.url).startswith("https://")
    except (httpx.HTTPError, OSError):
        pass

    tech = fingerprint(response)
    return {
        "host": host,
        "final_url": str(response.url)[:300],
        "status": response.status_code,
        "headers": headers,
        "frame_protection": bool(frame),
        "cookies": parse_cookies(response)[:30],
        "https_redirect": https_redirect,
        "tech": tech,
        "wordpress": wordpress_status(tech),
    }
