"""HMAC-SHA256 authentication shared with Drupal (jpf_algo AlgoClient).

Requests and responses are signed over: method, path, timestamp and the
SHA-256 of the body. A response is bound to its request: its "method" is
RESPONSE and its "path" is the request signature.
"""

import hashlib
import hmac
import re
import time
from typing import NamedTuple

from config import read_secret

TIMESTAMP_HEADER = "X-Jpf-Timestamp"
SIGNATURE_HEADER = "X-Jpf-Signature"
RESPONSE_METHOD = "RESPONSE"
MIN_KEY_LENGTH = 32
MAX_CLOCK_SKEW = 30
# ASCII digits only: str.isdigit() accepts other digits ("²") that int() rejects.
TIMESTAMP_PATTERN = re.compile(r"[0-9]{1,12}")
# Lowercase hexadecimal SHA-256: hmac.compare_digest() rejects non-ASCII strings.
SIGNATURE_PATTERN = re.compile(r"[0-9a-f]{64}")


class AuthError(Exception):
    """Missing key or invalid signature."""


class Message(NamedTuple):
    method: str
    path: str
    timestamp: str
    body: bytes


def load_key() -> bytes:
    """Return the shared key, read on each call (rotation without restart)."""
    key = read_secret("algo_api_key", "JPF_ALGO_API_KEY")
    if len(key) < MIN_KEY_LENGTH:
        raise AuthError("API key missing or too short")
    return key.encode()


def sign(key: bytes, message: Message) -> str:
    payload = "\n".join(
        (message.method.upper(), message.path, message.timestamp, hashlib.sha256(message.body).hexdigest())
    )
    return hmac.new(key, payload.encode(), hashlib.sha256).hexdigest()


def verify(key: bytes, message: Message, signature: str, now: float | None = None) -> None:
    """Raise AuthError unless the signature is valid and recent."""
    if not TIMESTAMP_PATTERN.fullmatch(message.timestamp):
        raise AuthError("Invalid timestamp")
    current = time.time() if now is None else now
    if abs(current - int(message.timestamp)) > MAX_CLOCK_SKEW:
        raise AuthError("Expired timestamp")
    if not SIGNATURE_PATTERN.fullmatch(signature) or not hmac.compare_digest(sign(key, message), signature):
        raise AuthError("Invalid signature")
