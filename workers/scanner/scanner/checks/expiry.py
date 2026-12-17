"""Domain registration expiry and registrar, via RDAP (the modern WHOIS). Passive."""
from ..net import get_json


def check(domain: str) -> dict:
    data = get_json(f"https://rdap.org/domain/{domain}", timeout=20.0)
    if not data:
        return {"expires_at": None, "registrar": None}

    expires = next((e.get("eventDate") for e in data.get("events", []) if e.get("eventAction") == "expiration"), None)
    registrar = None
    for entity in data.get("entities", []):
        if "registrar" in entity.get("roles", []):
            vcard = entity.get("vcardArray", [None, []])[1]
            registrar = next((v[3] for v in vcard if v and v[0] == "fn"), None)
    return {"expires_at": expires, "registrar": registrar}
