"""Account footprint for a verified username: which public services have a profile under that name.

Only public profile lookups (Sherlock / Maigret style). Nothing that sends anything to the person:
no password-reset or sign-up probing, which triggers emails and breaks most sites' terms.
Each result is True (profile found), False (no such profile) or None (the site did not answer clearly).
"""
from __future__ import annotations

import re
from concurrent.futures import ThreadPoolExecutor

import httpx

from ..net import USER_AGENT

# Anti-bot pages answer 200 for anything: they mean "unknown", never "found".
CHALLENGE_MARKERS = ("Client Challenge", "Just a moment...", "cf-browser-verification", "challenge-platform", "captcha")

USERNAME_RE = re.compile(r"^[A-Za-z0-9][A-Za-z0-9._-]{1,38}$")

# kind: "status" -> 200 = found, 404 (or 410) = not found
#       "json_list" -> non-empty JSON list (or list under `key`) = found
#       "json_not_null" -> body is not "null" = found
#       "text_absent" -> 200 and `text` absent from the body = found
SITES = [
    # name, category, check url, kind, extra, public profile url, deletion
    ("GitHub", "professional", "https://api.github.com/users/{u}", "status", None, "https://github.com/{u}", "https://github.com/settings/admin"),
    ("GitLab", "professional", "https://gitlab.com/api/v4/users?username={u}", "json_list", None, "https://gitlab.com/{u}", "https://gitlab.com/-/profile/account"),
    ("Codeberg", "professional", "https://codeberg.org/api/v1/users/{u}", "status", None, "https://codeberg.org/{u}", "https://codeberg.org/user/settings/account"),
    ("Docker Hub", "professional", "https://hub.docker.com/v2/users/{u}/", "status", None, "https://hub.docker.com/u/{u}", None),
    ("Keybase", "professional", "https://keybase.io/_/api/1.0/user/lookup.json?usernames={u}", "json_list", "them", "https://keybase.io/{u}", "https://keybase.io/account/delete_me"),
    ("DEV Community", "professional", "https://dev.to/api/users/by_username?url={u}", "status", None, "https://dev.to/{u}", "https://dev.to/settings/account"),
    ("Codewars", "professional", "https://www.codewars.com/api/v1/users/{u}", "status", None, "https://www.codewars.com/users/{u}", None),
    ("Trello", "professional", "https://trello.com/1/members/{u}", "status", None, "https://trello.com/u/{u}", None),
    ("Replit", "professional", "https://replit.com/@{u}", "status", None, "https://replit.com/@{u}", "https://replit.com/account"),
    ("Reddit", "social", "https://www.reddit.com/user/{u}/about.json", "status", None, "https://www.reddit.com/user/{u}", "https://www.reddit.com/settings/account"),
    ("Mastodon (mastodon.social)", "social", "https://mastodon.social/api/v1/accounts/lookup?acct={u}", "status", None, "https://mastodon.social/@{u}", "https://mastodon.social/settings/delete"),
    ("Telegram", "social", "https://t.me/{u}", "text_absent", "tgme_page_icon", "https://t.me/{u}", "https://my.telegram.org/deactivate"),
    ("Gravatar", "social", "https://en.gravatar.com/{u}.json", "status", None, "https://gravatar.com/{u}", None),
    ("Linktree", "social", "https://linktr.ee/{u}", "status", None, "https://linktr.ee/{u}", None),
    ("Hacker News", "forums", "https://hacker-news.firebaseio.com/v0/user/{u}.json", "json_not_null", None, "https://news.ycombinator.com/user?id={u}", None),
    ("Wikipédia (en)", "forums", "https://en.wikipedia.org/w/api.php?action=query&list=users&ususers={u}&format=json", "wiki", None, "https://en.wikipedia.org/wiki/User:{u}", None),
    ("Pastebin", "forums", "https://pastebin.com/u/{u}", "status", None, "https://pastebin.com/u/{u}", None),
    ("Lichess", "gaming", "https://lichess.org/api/user/{u}", "status", None, "https://lichess.org/@/{u}", "https://lichess.org/account/close"),
    ("Chess.com", "gaming", "https://api.chess.com/pub/player/{u}", "status", None, "https://www.chess.com/member/{u}", None),
    ("Speedrun.com", "gaming", "https://www.speedrun.com/api/v1/users/{u}", "status", None, "https://www.speedrun.com/users/{u}", None),
    ("Steam", "gaming", "https://steamcommunity.com/id/{u}", "text_absent", "The specified profile could not be found", "https://steamcommunity.com/id/{u}", "https://help.steampowered.com/wizard/HelpDeleteAccount"),
    ("SoundCloud", "media", "https://soundcloud.com/{u}", "status", None, "https://soundcloud.com/{u}", "https://soundcloud.com/settings/account"),
    ("Vimeo", "media", "https://vimeo.com/{u}", "status", None, "https://vimeo.com/{u}", "https://vimeo.com/settings/account/general"),
    ("Letterboxd", "media", "https://letterboxd.com/{u}/", "status", None, "https://letterboxd.com/{u}/", "https://letterboxd.com/settings/"),
    ("MyAnimeList", "media", "https://api.jikan.moe/v4/users/{u}", "status", None, "https://myanimelist.net/profile/{u}", None),
    ("Duolingo", "media", "https://www.duolingo.com/2017-06-30/users?username={u}&fields=users", "json_list", "users", "https://www.duolingo.com/profile/{u}", "https://www.duolingo.com/settings/account"),
]


def probe(client: httpx.Client, site: tuple, username: str) -> dict:
    name, category, url, kind, extra, profile, deletion = site
    result = {"site": name, "category": category, "profile_url": profile.format(u=username), "delete_url": deletion, "exists": None}
    try:
        r = client.get(url.format(u=username))
    except httpx.HTTPError:
        return result

    if r.status_code in (404, 410):
        result["exists"] = False
    elif r.status_code != 200:
        return result  # 403 / 429 / 5xx: the site refused to answer, we do not guess
    elif "html" in r.headers.get("content-type", "") and any(m in r.text[:20000] for m in CHALLENGE_MARKERS):
        return result
    elif kind == "status":
        result["exists"] = True
    elif kind == "json_list":
        try:
            data = r.json()
            items = data.get(extra) if extra and isinstance(data, dict) else data
            result["exists"] = bool(items) and any(items)
        except ValueError:
            pass
    elif kind == "json_not_null":
        result["exists"] = r.text.strip() not in ("", "null")
    elif kind == "text_absent":
        result["exists"] = extra not in r.text
    elif kind == "wiki":
        try:
            users = r.json()["query"]["users"]
            result["exists"] = bool(users) and "missing" not in users[0] and "invalid" not in users[0]
        except (ValueError, KeyError):
            pass

    # Public display name, when the service exposes one: lets the platform score how well the
    # profile matches the person's identity, and flag likely homonyms (false positives).
    if result["exists"]:
        result["display_name"] = extract_name(name, r)
    return result


def extract_name(site: str, r: httpx.Response) -> str | None:
    try:
        data = r.json()
    except ValueError:
        return None
    try:
        value = {
            "GitHub": lambda d: d.get("name"),
            "GitLab": lambda d: (d[0].get("name") if d else None),
            "Keybase": lambda d: (d.get("them") or [{}])[0].get("profile", {}).get("full_name"),
            "Codeberg": lambda d: d.get("full_name"),
            "DEV Community": lambda d: d.get("name"),
            "Chess.com": lambda d: d.get("name"),
            "MyAnimeList": lambda d: (d.get("data") or {}).get("username"),
        }.get(site, lambda d: None)(data)
    except (KeyError, IndexError, TypeError, AttributeError):
        return None
    value = (value or "").strip()
    return value[:80] or None


def check(username: str) -> dict:
    if not USERNAME_RE.match(username):
        raise ValueError("invalid username")
    # Fixed, well-known public hosts only; the username is the only variable part.
    with httpx.Client(timeout=httpx.Timeout(10.0, connect=5.0), headers={"User-Agent": USER_AGENT, "Accept": "application/json, text/html"}, follow_redirects=True) as client:
        with ThreadPoolExecutor(max_workers=8) as pool:
            accounts = list(pool.map(lambda s: probe(client, s, username), SITES))
    return {"accounts": accounts, "sites_checked": len(SITES)}
