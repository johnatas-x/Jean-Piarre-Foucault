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


Stats = list[tuple[int, float | None, str | None]]
Draws = list[tuple[int | None, ...]]


def fake_conn(balls: Stats, lucky: Stats, draws: Draws | None = None) -> MagicMock:
    """Fetched in order: classic balls stats, lucky balls stats, recent draws (ball_1…ball_5, ball_0)."""
    conn = MagicMock()
    conn.cursor.return_value.fetchall.side_effect = [balls, lucky, draws or []]
    return conn


def test_version_pattern() -> None:
    assert all(VERSION_PATTERN.match(name) for name in ("v1", "v5", "v10"))
    assert not any(VERSION_PATTERN.match(name) for name in ("v0", "v", "v5_old", "helpers", "V5"))


def test_engines_expose_predict() -> None:
    for engine in load_engines().values():
        assert callable(engine.predict)


def test_example_engine_picks_best_balls() -> None:
    module = load_example()
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, 10.0 - ball, None) for ball in range(1, 11)]
    assert module.predict(fake_conn(balls, lucky), "Saturday") == ([45, 46, 47, 48, 49], 1)


def test_example_engine_ties_and_missing_stats() -> None:
    module = load_example()
    assert module.predict(fake_conn([], []), "Saturday") == ([1, 2, 3, 4, 5], 1)


def test_example_engine_ignores_null_percentages() -> None:
    module = load_example()
    balls = [(ball, None if ball > 40 else float(ball), None) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, [(3, None, "Saturday"), (2, 1.0, None)]), "Saturday") == (
        [36, 37, 38, 39, 40],
        2,
    )


def test_example_engine_prefers_best_day() -> None:
    module = load_example()
    best_days = {3: "Saturday", 7: "Monday or Saturday", 12: "Monday", 20: "Saturday or Wednesday"}
    balls = [(ball, float(ball), best_days.get(ball)) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 2 else None) for ball in range(1, 11)]
    # Saturday balls first (by percentage), then the best percentages.
    assert module.predict(fake_conn(balls, lucky), "Saturday") == ([3, 7, 20, 48, 49], 2)


def test_example_engine_best_day_on_other_day() -> None:
    module = load_example()
    best_days = {3: "Saturday", 7: "Monday or Saturday", 12: "Monday"}
    balls = [(ball, float(ball), best_days.get(ball)) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, []), "Monday") == ([7, 12, 47, 48, 49], 1)


def test_example_engine_without_draw_day() -> None:
    module = load_example()
    balls = [(ball, float(ball), "Saturday" if ball < 6 else None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 1 else None) for ball in range(1, 11)]
    # Unknown draw day: level 1 behaviour.
    assert module.predict(fake_conn(balls, lucky), None) == ([45, 46, 47, 48, 49], 10)


def test_example_engine_prefers_recent_frequency() -> None:
    module = load_example()
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), None) for ball in range(1, 11)]
    draws: Draws = [(1, 2, 3, 4, 5, 3), (1, 2, 3, 6, 7, 3), (1, 2, 8, 9, None, None)]
    # Most drawn recently first (1, 2: 3 times; 3: twice), then the best percentages among the balls drawn once.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([1, 2, 3, 8, 9], 3)


def test_example_engine_best_day_before_recent_frequency() -> None:
    module = load_example()
    balls = [(ball, float(ball), "Saturday" if ball in {40, 41} else None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 9 else None) for ball in range(1, 11)]
    draws: Draws = [(1, 2, 3, 4, 5, 1)] * 2
    # Draw day balls first, then the recent ones (tied: by percentage).
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([3, 4, 5, 40, 41], 9)


def test_example_engine_queries_recent_draws_of_the_version() -> None:
    module = load_example()
    conn = fake_conn([], [])
    module.predict(conn, None)
    query, params = conn.cursor.return_value.execute.call_args.args
    assert "FROM lotto_draws WHERE version = %s" in query
    assert "LIMIT %s" in query
    assert params == ("v5", module.RECENT_DRAWS)
