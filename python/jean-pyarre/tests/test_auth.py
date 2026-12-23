import pytest

from auth import AuthError, Message, load_key, sign, verify

KEY = b"k" * 32
NOW = 1_800_000_000


def test_valid_signature() -> None:
    signature = sign(KEY, Message("post", "/v5/prediction", str(NOW), b""))
    verify(KEY, Message("POST", "/v5/prediction", str(NOW), b""), signature, now=NOW + 10)


@pytest.mark.parametrize(
    ("method", "path", "timestamp", "body"),
    [
        ("GET", "/v5/prediction", str(NOW), b""),
        ("POST", "/v4/prediction", str(NOW), b""),
        ("POST", "/v5/prediction", str(NOW + 1), b""),
        ("POST", "/v5/prediction", str(NOW), b"x"),
    ],
)
def test_tampered_request(method: str, path: str, timestamp: str, body: bytes) -> None:
    signature = sign(KEY, Message("POST", "/v5/prediction", str(NOW), b""))
    with pytest.raises(AuthError, match="Invalid signature"):
        verify(KEY, Message(method, path, timestamp, body), signature, now=NOW)


def test_other_key() -> None:
    signature = sign(b"o" * 32, Message("POST", "/v5/prediction", str(NOW), b""))
    with pytest.raises(AuthError, match="Invalid signature"):
        verify(KEY, Message("POST", "/v5/prediction", str(NOW), b""), signature, now=NOW)


@pytest.mark.parametrize("timestamp", [str(NOW - 31), str(NOW + 31)])
def test_expired_timestamp(timestamp: str) -> None:
    signature = sign(KEY, Message("POST", "/", timestamp, b""))
    with pytest.raises(AuthError, match="Expired"):
        verify(KEY, Message("POST", "/", timestamp, b""), signature, now=NOW)


@pytest.mark.parametrize("timestamp", ["", "abc", "-1", "1.5", "²", "1" * 13])
def test_invalid_timestamp(timestamp: str) -> None:
    with pytest.raises(AuthError, match="Invalid timestamp"):
        verify(KEY, Message("POST", "/", timestamp, b""), "", now=NOW)


@pytest.mark.parametrize("signature", ["", "é", "é" * 64, "A" * 64, "0" * 63])
def test_malformed_signature(signature: str) -> None:
    with pytest.raises(AuthError, match="Invalid signature"):
        verify(KEY, Message("POST", "/", str(NOW), b""), signature, now=NOW)


@pytest.mark.parametrize("value", ["", "short"])
def test_missing_or_short_key(monkeypatch: pytest.MonkeyPatch, tmp_path: object, value: str) -> None:
    monkeypatch.setenv("JPF_ALGO_API_KEY", value)
    monkeypatch.setattr("config.SECRETS_DIR", tmp_path)
    with pytest.raises(AuthError, match="API key"):
        load_key()
