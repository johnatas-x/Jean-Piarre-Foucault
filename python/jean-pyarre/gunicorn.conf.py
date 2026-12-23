"""Gunicorn settings (DDEV and production)."""

import os

wsgi_app = "app:create_app()"
bind = f"0.0.0.0:{os.environ.get('PYTHON_PORT', '5000')}"
workers = int(os.environ.get("GUNICORN_WORKERS", "2"))
# Predictions may be long (machine learning levels).
timeout = 120
# Read-only root filesystem: heartbeat files in memory.
worker_tmp_dir = "/dev/shm"  # noqa: S108 (Gunicorn recommendation)
# Small requests only (no body, few headers).
limit_request_line = 1024
limit_request_fields = 32
limit_request_field_size = 1024
accesslog = "-"
reload = os.environ.get("GUNICORN_RELOAD") == "1"
# No control socket (~/.gunicorn: read-only root filesystem, no remote control needed).
control_socket_disable = True
