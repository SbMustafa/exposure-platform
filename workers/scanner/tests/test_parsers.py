import pytest

from scanner.checks.mail_security import parse_dmarc, parse_spf
from scanner.checks.subdomains import matches_takeover_service
from scanner.main import DOMAIN_RE, run_job
from scanner.net import BlockedAddress, is_public_ip, resolve_public


def test_spf_parsing():
    spf = parse_spf("v=spf1 include:_spf.google.com mx a:mail.example.fr ~all")
    assert spf["all"] == "~"
    assert spf["lookups"] == 3
    assert spf["includes"] == ["_spf.google.com"]
    assert parse_spf("v=spf1 +all")["all"] == "+"
    assert parse_spf("v=spf1 mx")["all"] is None
    assert parse_spf("v=spf1 redirect=_spf.google.com")["redirect"] == "_spf.google.com"


def test_dmarc_parsing():
    d = parse_dmarc("v=DMARC1; p=none; rua=mailto:d@example.fr; pct=50")
    assert d["p"] == "none" and d["pct"] == 50 and d["rua"] == "mailto:d@example.fr"
    assert parse_dmarc("v=DMARC1; p=Reject")["p"] == "reject"


def test_takeover_fingerprints():
    assert matches_takeover_service("old-shop.myshopify.com")
    assert matches_takeover_service("bucket.s3-website-eu-west-1.amazonaws.com")
    assert matches_takeover_service("foo.github.io")
    assert not matches_takeover_service("mail.example.fr")
    assert not matches_takeover_service("notgithub.io.example.com")


@pytest.mark.parametrize("ip,public", [
    ("8.8.8.8", True), ("10.0.0.1", False), ("127.0.0.1", False), ("169.254.169.254", False),
    ("172.18.0.3", False), ("192.168.1.1", False), ("::1", False), ("100.64.0.1", False), ("garbage", False),
])
def test_only_public_addresses_are_allowed(ip, public):
    assert is_public_ip(ip) is public


def test_internal_hosts_are_refused():
    with pytest.raises(BlockedAddress):
        resolve_public("localhost")


@pytest.mark.parametrize("domain,ok", [
    ("example.fr", True), ("sub.example.co.uk", True), ("xn--bcher-kva.example", True),
    ("localhost", False), ("example.fr; rm -rf /", False), ("-bad.fr", False), ("a.b", False), ("127.0.0.1", False),
])
def test_domain_validation(domain, ok):
    assert bool(DOMAIN_RE.match(domain)) is ok


def test_light_checks_need_a_verified_domain(monkeypatch):
    called = []
    monkeypatch.setattr("scanner.checks.tls.check", lambda host: called.append("tls"))
    monkeypatch.setattr("scanner.checks.web.check", lambda host: called.append("http"))
    monkeypatch.setattr("scanner.main.web_host", lambda d: d)
    out = run_job({"id": "x", "domain": "example.fr", "checks": ["tls", "http"], "verified": False})
    assert out["checks"] == [] and called == []


def test_footprint_rejects_bad_usernames_and_unverified_jobs():
    from scanner.checks import footprint
    for bad in ["", "a", "../etc", "user name", "x" * 60, "u@evil.com", "-lead"]:
        with pytest.raises(ValueError):
            footprint.check(bad)
    with pytest.raises(ValueError):
        run_job({"kind": "footprint", "username": "octocat", "verified": False})


def test_footprint_interprets_answers(monkeypatch):
    import httpx
    from scanner.checks import footprint

    def handler(request):
        url = str(request.url)
        if "api.github.com" in url:
            return httpx.Response(200, json={"login": "octocat"})
        if "gitlab.com" in url:
            return httpx.Response(200, json=[])
        if "reddit.com" in url:
            return httpx.Response(429)
        if "hacker-news" in url:
            return httpx.Response(200, text="null")
        if "soundcloud" in url:
            return httpx.Response(200, html="<title>Client Challenge</title>")
        if "steamcommunity" in url:
            return httpx.Response(200, text="<p>The specified profile could not be found.</p>")
        return httpx.Response(404)

    real_client = httpx.Client
    monkeypatch.setattr(footprint.httpx, "Client", lambda **kw: real_client(transport=httpx.MockTransport(handler), **{k: v for k, v in kw.items() if k != "transport"}))
    accounts = {a["site"]: a["exists"] for a in footprint.check("octocat")["accounts"]}
    assert accounts["GitHub"] is True
    assert accounts["GitLab"] is False
    assert accounts["Reddit"] is None, "rate-limited sites are unknown, not absent"
    assert accounts["Hacker News"] is False
    assert accounts["Steam"] is False
    assert accounts["SoundCloud"] is None, "an anti-bot page is not a profile"


def test_broker_url_building_and_scoring():
    from scanner.checks import broker
    ident = {"first_name": "Jean", "last_name": "Martin", "city": "Lyon"}
    url = broker.build_url("https://x.test/s?q={name}&c={city}", ident)
    assert "Jean+Martin" in url and "Lyon" in url

    assert broker.score("... Jean Martin vit a Lyon ...", ident) == ("high", True)
    assert broker.score("Jean Martin, profil", ident) == ("medium", True)
    assert broker.score("un certain Martin", ident) == ("low", True)
    assert broker.score("personne ici", ident) == ("unknown", False)


def test_broker_job_needs_verification_and_a_name():
    from scanner.checks import broker
    from scanner.main import run_job
    with pytest.raises(ValueError):
        run_job({"kind": "broker", "verified": False, "identity": {"name": "Jean Martin"}, "targets": []})
    with pytest.raises(ValueError):
        broker.check({}, [])
