"""TLS certificate and protocol setup. Light check: behaves like a normal visitor (a few handshakes)."""
from __future__ import annotations

import socket
import ssl
from datetime import datetime, timezone

from cryptography import x509

from ..net import resolve_public


def _handshake(host: str, ip: str, context: ssl.SSLContext) -> ssl.SSLSocket:
    sock = socket.create_connection((ip, 443), timeout=8)
    return context.wrap_socket(sock, server_hostname=host)


def legacy_protocol_enabled(host: str, ip: str, version: ssl.TLSVersion) -> bool:
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE
    try:
        ctx.set_ciphers("DEFAULT:@SECLEVEL=0")
        ctx.minimum_version = version
        ctx.maximum_version = version
    except (ValueError, ssl.SSLError):
        return False
    try:
        with _handshake(host, ip, ctx):
            return True
    except (OSError, ssl.SSLError):
        return False


def check(host: str) -> dict:
    ip = resolve_public(host)[0]

    # 1. Certificate, read without validation so we can report what is wrong with it.
    raw = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
    raw.check_hostname = False
    raw.verify_mode = ssl.CERT_NONE
    with _handshake(host, ip, raw) as s:
        der = s.getpeercert(binary_form=True)
        protocol = s.version()
    cert = x509.load_der_x509_certificate(der)
    not_after = cert.not_valid_after_utc
    try:
        san = cert.extensions.get_extension_for_class(x509.SubjectAlternativeName).value.get_values_for_type(x509.DNSName)
    except x509.ExtensionNotFound:
        san = []

    # 2. Does it validate (chain + hostname)?
    error = None
    try:
        with _handshake(host, ip, ssl.create_default_context()):
            pass
    except ssl.SSLCertVerificationError as e:
        error = e.verify_message or str(e)
    except (OSError, ssl.SSLError) as e:
        error = type(e).__name__

    return {
        "host": host,
        "protocol": protocol,
        "issuer": cert.issuer.rfc4514_string()[:300],
        "not_after": not_after.isoformat(),
        "days_left": (not_after - datetime.now(timezone.utc)).days,
        "san": san[:50],
        "valid": error is None,
        "error": error,
        "tls1_0": legacy_protocol_enabled(host, ip, ssl.TLSVersion.TLSv1),
        "tls1_1": legacy_protocol_enabled(host, ip, ssl.TLSVersion.TLSv1_1),
    }
