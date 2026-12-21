"""Runtime configuration: environment variables first, then secret files."""

import os
from pathlib import Path

SECRETS_DIR = Path(os.environ.get("JPF_SECRETS_DIR", "/run/secrets/jpf"))


def read_secret(name: str, env_var: str) -> str:
    """Return a secret from its environment variable or its file ('' if missing)."""
    value = os.environ.get(env_var, "")
    if value:
        return value.strip()
    secret_file = SECRETS_DIR / name
    if secret_file.is_file():
        return secret_file.read_text(encoding="utf-8").strip()
    return ""
