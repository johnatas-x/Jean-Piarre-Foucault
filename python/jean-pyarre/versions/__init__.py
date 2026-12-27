"""Prediction engines: one module per lottery version (vN.py) exposing predict()."""

import importlib
import logging
import pkgutil
import re
from typing import NamedTuple, Protocol

from database import Connection

logger = logging.getLogger(__name__)

VERSION_PATTERN = re.compile(r"^v[1-9]\d*$")


class Prediction(NamedTuple):
    balls: list[int]
    lucky: int
    # Weight of each ranking criterion by drum: {"balls": {"day": 0.2, …}, "lucky": {…}} (None: no weights).
    weights: dict[str, dict[str, float]] | None = None


class Engine(Protocol):
    def predict(self, conn: Connection, draw_day: str | None) -> Prediction:
        """Return the classic balls and the lucky ball of the next draw (week day, None if unknown)."""
        ...


def load_engines() -> dict[str, Engine]:
    """Import every vN module of this package exposing a predict() function."""
    engines: dict[str, Engine] = {}
    for module_info in pkgutil.iter_modules(__path__):
        if not VERSION_PATTERN.match(module_info.name):
            continue
        module = importlib.import_module(f"{__name__}.{module_info.name}")
        if callable(getattr(module, "predict", None)):
            engines[module_info.name] = module
        else:
            logger.warning("Version %s has no predict() function: ignored", module_info.name)
    return engines
