"""People-search / data-broker lookup for the platform's own user, by their verified identity.

Searches only the public result pages of brokers the platform catalogs as searchable, filling each
broker's search URL with the user's name (and city). It never logs in or submits a form; it reads the
public page and scores how strongly the identity appears. Pages that block bots or need JavaScript
answer "unknown" — a candidate the user checks by hand. Scoped to the user's OWN identity, so they can
find and remove their data; never a bulk search of other people.
"""
from __future__ import annotations

from concurrent.futures import ThreadPoolExecutor
from urllib.parse import quote_plus

import httpx

from ..net import BlockedAddress, http_get

CHALLENGE_MARKERS = ("Client Challenge", "Just a moment...", "cf-browser-verification", "challenge-platform", "captcha", "Enable JavaScript")


def build_url(pattern: str, identity: dict) -> str:
    first = (identity.get("first_name") or "").strip()
    last = (identity.get("last_name") or "").strip()
    name = (identity.get("name") or f"{first} {last}").strip()
    city = (identity.get("city") or "").strip()
    return (pattern
            .replace("{name}", quote_plus(name))
            .replace("{first}", quote_plus(first))
            .replace("{last}", quote_plus(last))
            .replace("{city}", quote_plus(city)))


def score(text: str, identity: dict) -> tuple[str, bool]:
    """Confidence that this result page is about the user, from name/city presence."""
    body = text.lower()
    first = (identity.get("first_name") or "").strip().lower()
    last = (identity.get("last_name") or "").strip().lower()
    name = (identity.get("name") or f"{first} {last}").strip().lower()
    city = (identity.get("city") or "").strip().lower()

    have_name = bool(name) and name in body
    have_last = bool(last) and last in body
    have_city = bool(city) and city in body

    if have_name and have_city:
        return "high", True
    if have_name:
        return "medium", True
    if have_last:
        return "low", True
    return "unknown", False


def probe(target: dict, identity: dict) -> dict:
    pattern = str(target.get("search_url_pattern") or "")
    result = {"broker_id": target.get("id"), "confidence": "unknown", "matched": False, "url": None}
    if not pattern:
        return result
    url = build_url(pattern, identity)
    result["url"] = url
    try:
        response, _ = http_get(url)
    except (BlockedAddress, httpx.HTTPError, ValueError):
        return result  # could not fetch → the user verifies by hand

    if response.status_code != 200:
        return result
    text = response.text[:200000]
    if any(m in text for m in CHALLENGE_MARKERS):
        return result  # bot wall / JS: unknown, never a false "found"

    result["confidence"], result["matched"] = score(text, identity)
    return result


def check(identity: dict, targets: list[dict]) -> dict:
    name = (identity.get("name") or f"{identity.get('first_name', '')} {identity.get('last_name', '')}").strip()
    if not name:
        raise ValueError("identity has no name")
    with ThreadPoolExecutor(max_workers=6) as pool:
        listings = list(pool.map(lambda t: probe(t, identity), targets))
    return {"listings": listings, "brokers_checked": len(targets)}
