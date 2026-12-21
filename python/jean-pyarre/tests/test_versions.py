import importlib.machinery
import importlib.util
from pathlib import Path
from types import ModuleType
from unittest.mock import MagicMock

from versions import VERSION_PATTERN, load_engines

EXAMPLE = Path(__file__).resolve().parent.parent / "versions" / "v5.py.example"


def load_example() -> ModuleType:
    loader = importlib.machinery.SourceFileLoader("v5_example", str(EXAMPLE))
    spec = importlib.util.spec_from_loader(loader.name, loader)
    assert spec
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    return module


def fake_conn(*results: list[tuple[int, float]]) -> MagicMock:
    conn = MagicMock()
    conn.cursor.return_value.fetchall.side_effect = list(results)
    return conn


def test_version_pattern() -> None:
    assert all(VERSION_PATTERN.match(name) for name in ("v1", "v5", "v10"))
    assert not any(VERSION_PATTERN.match(name) for name in ("v0", "v", "v5_old", "helpers", "V5"))


def test_engines_expose_predict() -> None:
    for engine in load_engines().values():
        assert callable(engine.predict)


def test_example_engine_picks_best_balls() -> None:
    module = load_example()
    balls = [(ball, float(ball)) for ball in range(1, 50)]
    lucky = [(ball, 10.0 - ball) for ball in range(1, 11)]
    assert module.predict(fake_conn(balls, lucky)) == ([45, 46, 47, 48, 49], 1)


def test_example_engine_ties_and_missing_stats() -> None:
    module = load_example()
    assert module.predict(fake_conn([], [])) == ([1, 2, 3, 4, 5], 1)


def test_example_engine_ignores_null_percentages() -> None:
    module = load_example()
    balls = [(ball, None if ball > 40 else float(ball)) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, [(3, None), (2, 1.0)])) == ([36, 37, 38, 39, 40], 2)
