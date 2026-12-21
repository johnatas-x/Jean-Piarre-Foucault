import time
from collections.abc import Callable, Iterator
from typing import Any
from unittest.mock import MagicMock

import pytest
from flask.testing import FlaskClient
from werkzeug.test import TestResponse

from app import create_app
from auth import SIGNATURE_HEADER, TIMESTAMP_HEADER, Message, sign

KEY = "k" * 32


class FakeEngine:
    def __init__(self, result: tuple[list[int], int] | Exception) -> None:
        self.result = result

    def predict(self, conn: Any) -> tuple[list[int], int]:
        if isinstance(self.result, Exception):
            raise self.result
        return self.result


@pytest.fixture(autouse=True)
def api_key(monkeypatch: pytest.MonkeyPatch) -> str:
    monkeypatch.setenv("JPF_ALGO_API_KEY", KEY)
    return KEY


@pytest.fixture
def engines() -> dict[str, Any]:
    return {"v5": FakeEngine(([3, 12, 25, 33, 41], 7))}


@pytest.fixture
def client(engines: dict[str, Any]) -> Iterator[FlaskClient]:
    app = create_app(engines, connect=MagicMock)
    yield app.test_client()


def signed_headers(method: str, path: str, body: bytes = b"", timestamp: int | None = None) -> dict[str, str]:
    ts = str(int(time.time()) if timestamp is None else timestamp)
    return {TIMESTAMP_HEADER: ts, SIGNATURE_HEADER: sign(KEY.encode(), Message(method, path, ts, body))}


@pytest.fixture
def signed_post(client: FlaskClient) -> Callable[[str], TestResponse]:
    def post(path: str) -> TestResponse:
        return client.post(path, headers=signed_headers("POST", path))

    return post
