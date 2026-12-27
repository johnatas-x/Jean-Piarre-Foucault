import time
from collections.abc import Callable
from pathlib import Path
from typing import Any
from unittest.mock import MagicMock

import mysql.connector
import pytest
from flask.testing import FlaskClient
from werkzeug.test import TestResponse

import app as app_module
from app import check, create_app
from auth import RESPONSE_METHOD, SIGNATURE_HEADER, TIMESTAMP_HEADER, Message, sign, verify
from conftest import BODY, KEY, FakeEngine, signed_headers
from versions import Prediction

PATH = "/v5/prediction"


def test_health_is_public(client: FlaskClient) -> None:
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json == {"status": "ok"}
    assert SIGNATURE_HEADER not in response.headers


def test_prediction(signed_post: Callable[..., TestResponse], engines: dict[str, Any]) -> None:
    response = signed_post(PATH)
    assert response.status_code == 200
    assert response.json == {"version": "v5", "balls": [3, 12, 25, 33, 41], "lucky": 7, "weights": None}
    assert response.headers["Cache-Control"] == "no-store"
    assert response.headers["X-Content-Type-Options"] == "nosniff"
    assert engines["v5"].draw_days == ["Saturday"]


def test_prediction_weights(signed_post: Callable[..., TestResponse], engines: dict[str, Any]) -> None:
    weights = {"balls": {"day": 0.25, "delay": 0.75}, "lucky": {"day": 1.0}}
    engines["v5"] = FakeEngine(Prediction([3, 12, 25, 33, 41], 7, weights))
    assert signed_post(PATH).json == {"version": "v5", "balls": [3, 12, 25, 33, 41], "lucky": 7, "weights": weights}


def test_prediction_unknown_draw_day(signed_post: Callable[..., TestResponse], engines: dict[str, Any]) -> None:
    assert signed_post(PATH, b'{"draw_day":null}').status_code == 200
    assert engines["v5"].draw_days == [None]


@pytest.mark.parametrize(
    ("body", "message"),
    [
        (b"", "Invalid request"),
        (b"not json", "Invalid request"),
        (b'["Saturday"]', "Invalid request"),
        (b"{}", "Invalid request"),
        (b'{"draw_day":"Samedi"}', "Invalid draw day"),
        (b'{"draw_day":6}', "Invalid draw day"),
    ],
)
def test_invalid_body_is_rejected(
    signed_post: Callable[..., TestResponse], engines: dict[str, Any], body: bytes, message: str
) -> None:
    response = signed_post(PATH, body)
    assert response.status_code == 400
    assert response.json == {"error": message}
    assert engines["v5"].draw_days == []


def test_response_is_signed_and_bound_to_request(client: FlaskClient) -> None:
    headers = signed_headers("POST", PATH, BODY)
    response = client.post(PATH, data=BODY, content_type="application/json", headers=headers)
    message = Message(
        RESPONSE_METHOD, headers[SIGNATURE_HEADER], response.headers[TIMESTAMP_HEADER], response.get_data()
    )
    verify(KEY.encode(), message, response.headers[SIGNATURE_HEADER])


@pytest.mark.parametrize(
    "headers",
    [
        {},
        {TIMESTAMP_HEADER: str(int(time.time())), SIGNATURE_HEADER: "0" * 64},
        # Malformed headers (non-ASCII digit, non-ASCII signature): 401, not 500.
        {TIMESTAMP_HEADER: "²", SIGNATURE_HEADER: "0" * 64},
        {TIMESTAMP_HEADER: str(int(time.time())), SIGNATURE_HEADER: "é"},
        signed_headers("POST", "/v4/prediction"),
        signed_headers("POST", PATH, timestamp=int(time.time()) - 60),
    ],
)
def test_unsigned_or_invalid_request_is_rejected(client: FlaskClient, headers: dict[str, str]) -> None:
    response = client.post(PATH, headers=headers)
    assert response.status_code == 401
    assert response.json == {"error": "Unauthorized"}
    assert SIGNATURE_HEADER not in response.headers


def test_unknown_route_requires_signature_first(client: FlaskClient) -> None:
    assert client.get("/whatever").status_code == 401


def test_missing_key_rejects_everything(client: FlaskClient, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("JPF_ALGO_API_KEY", "")
    monkeypatch.setattr("config.SECRETS_DIR", Path("/nonexistent"))
    assert client.post(PATH, headers=signed_headers("POST", PATH)).status_code == 401


def test_unknown_version(signed_post: Callable[..., TestResponse]) -> None:
    response = signed_post("/v9/prediction")
    assert response.status_code == 404
    assert response.json == {"error": "Unknown version"}


def test_wrong_method(client: FlaskClient) -> None:
    response = client.get(PATH, headers=signed_headers("GET", PATH))
    assert response.status_code == 405
    assert response.json == {"error": "Method Not Allowed"}


def test_too_large_body(client: FlaskClient) -> None:
    body = b"x" * 2048
    response = client.post(PATH, data=body, headers=signed_headers("POST", PATH, body))
    assert response.status_code == 413


@pytest.mark.parametrize(
    ("engine_error", "status"),
    [(mysql.connector.Error("down"), 503), (RuntimeError("boom"), 500)],
)
def test_engine_errors(engine_error: Exception, status: int) -> None:
    engines: dict[str, Any] = {"v5": FakeEngine(engine_error)}
    client = create_app(engines, connect=MagicMock).test_client()
    response = client.post(PATH, data=BODY, content_type="application/json", headers=signed_headers("POST", PATH, BODY))
    assert response.status_code == status
    assert "boom" not in response.get_data(as_text=True)
    assert "down" not in response.get_data(as_text=True)


def test_signature_matches_drupal_vector() -> None:
    # Same vector as Drupal AlgoClientTest (SIGNATURE_VECTOR).
    expected = "781c5eedcd96a8edad54c26ed7dd38f1312e36cdee5675e29c8d119cce89b8e4"
    assert sign(KEY.encode(), Message("post", PATH, "1800000000", b"")) == expected


def test_check_fails_without_engine(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(app_module, "load_engines", dict)
    assert check() == 1


def test_check_succeeds_with_engines(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(app_module, "load_engines", lambda: {"v5": FakeEngine(Prediction([1, 2, 3, 4, 5], 1))})
    assert check() == 0
