"""Internal JSON API of the prediction engines, called by Drupal only (jpf_algo).

Never exposed: no Nginx proxy, every request except /health must be signed
(see auth.py), responses are signed too.
"""

import logging
import os
import sys
import time
from collections.abc import Callable
from contextlib import closing

import mysql.connector
from flask import Flask, Response, g, jsonify, request
from werkzeug.exceptions import HTTPException

from auth import (
    RESPONSE_METHOD,
    SIGNATURE_HEADER,
    TIMESTAMP_HEADER,
    AuthError,
    Message,
    load_key,
    sign,
    verify,
)
from database import Connection, get_connection
from versions import Engine, load_engines

logger = logging.getLogger(__name__)

# Tiny JSON request body: {"draw_day": "Saturday"} (predictions are computed from the database).
MAX_CONTENT_LENGTH = 1024

# Week days sent by Drupal (Days enum values).
DRAW_DAYS = frozenset({"Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"})


def error(status: int, message: str) -> tuple[Response, int]:
    return jsonify(error=message), status


def draw_day_from_request() -> str | None:
    """Return the week day of the next draw (None if unknown), ValueError if invalid."""
    data = request.get_json(silent=True)
    if not isinstance(data, dict) or "draw_day" not in data:
        raise ValueError("Invalid request")
    draw_day = data["draw_day"]
    if draw_day is None or (isinstance(draw_day, str) and draw_day in DRAW_DAYS):
        return draw_day
    raise ValueError("Invalid draw day")


def create_app(
    engines: dict[str, Engine] | None = None,
    connect: Callable[[], Connection] = get_connection,
) -> Flask:
    app = Flask(__name__)
    app.config["MAX_CONTENT_LENGTH"] = MAX_CONTENT_LENGTH
    loaded_engines = load_engines() if engines is None else engines

    @app.before_request
    def authenticate() -> tuple[Response, int] | None:
        if request.endpoint == "health":
            return None
        signature = request.headers.get(SIGNATURE_HEADER, "")
        try:
            key = load_key()
            message = Message(
                request.method,
                request.path,
                request.headers.get(TIMESTAMP_HEADER, ""),
                request.get_data(cache=True),
            )
            verify(key, message, signature)
        except AuthError as exc:
            # repr(): the decoded path may hold control characters (forged log lines).
            logger.warning("Rejected %r %r: %s", request.method, request.path, exc)
            return error(401, "Unauthorized")
        # The response is signed with the key of the request (rotation in between).
        g.key = key
        g.request_signature = signature
        return None

    @app.after_request
    def secure(response: Response) -> Response:
        response.headers["Cache-Control"] = "no-store"
        response.headers["X-Content-Type-Options"] = "nosniff"
        request_signature = g.get("request_signature")
        if request_signature:
            timestamp = str(int(time.time()))
            response.headers[TIMESTAMP_HEADER] = timestamp
            message = Message(RESPONSE_METHOD, request_signature, timestamp, response.get_data())
            response.headers[SIGNATURE_HEADER] = sign(g.key, message)
        return response

    @app.errorhandler(HTTPException)
    def http_error(exc: HTTPException) -> tuple[Response, int]:
        return error(exc.code or 500, exc.name)

    @app.errorhandler(Exception)
    def unexpected_error(exc: Exception) -> tuple[Response, int]:
        logger.exception("Unexpected error", exc_info=exc)
        return error(500, "Internal Server Error")

    @app.get("/health")
    def health() -> Response:
        return jsonify(status="ok")

    @app.post("/<version>/prediction")
    def prediction(version: str) -> Response | tuple[Response, int]:
        engine = loaded_engines.get(version)
        if engine is None:
            return error(404, "Unknown version")
        try:
            draw_day = draw_day_from_request()
        except ValueError as exc:
            return error(400, str(exc))
        try:
            with closing(connect()) as conn:
                prediction = engine.predict(conn, draw_day)
        except mysql.connector.Error:
            logger.exception("Database error (version %s)", version)
            return error(503, "Database unavailable")
        return jsonify(version=version, balls=prediction.balls, lucky=prediction.lucky, weights=prediction.weights)

    return app


def check() -> int:
    """Build the app (no DB access) to validate imports and engines, fail without engine."""
    engines = load_engines()
    create_app(engines)
    if not engines:
        print("Check mode: no engine (versions/vN.py, see versions/v5.py.example)", file=sys.stderr)
        return 1
    print(f"Check mode: application built successfully (engines: {', '.join(sorted(engines))})")
    return 0


logging.basicConfig(
    level=os.environ.get("LOG_LEVEL", "INFO").upper(),
    format="%(asctime)s %(levelname)s %(name)s: %(message)s",
)

if __name__ == "__main__" and "--check" in sys.argv:
    sys.exit(check())
