import importlib.machinery
import importlib.util
from collections import Counter, defaultdict
from datetime import date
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


# ball, percentage, best_day[, last, frequency]
Stats = list[tuple[int | float | str | None, ...]]
Draws = list[tuple[int | None, ...]]

# Date of the last draw (year, month, day).
LAST_DRAW = (2026, 12, 19)


def stats_rows(stats: Stats) -> Stats:
    """Missing last/frequency columns = NULL."""
    return [row + (None,) * (5 - len(row)) for row in stats]


def fake_conn(balls: Stats, lucky: Stats, draws: Draws | None = None) -> MagicMock:
    """Fetched in order: classic balls stats, lucky balls stats, version draws (date, ball_1…ball_5, ball_0)."""
    conn = MagicMock()
    conn.cursor.return_value.fetchall.side_effect = [stats_rows(balls), stats_rows(lucky), draws or []]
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
    draws: Draws = [
        (*LAST_DRAW, 1, 2, 3, 4, 5, 3),
        (*LAST_DRAW, 1, 2, 3, 6, 7, 3),
        (*LAST_DRAW, 1, 2, 8, 9, None, None),
    ]
    # Most drawn recently first (1, 2: 3 times; 3: twice), then among the balls drawn once the friends
    # of 1, 2, 3 (4…7: 3 times, 8, 9: twice), then the best percentages.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([1, 2, 3, 6, 7], 3)


def test_example_engine_best_day_before_recent_frequency() -> None:
    module = load_example()
    balls = [(ball, float(ball), "Saturday" if ball in {40, 41} else None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 9 else None) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * 2
    # Draw day balls first, then the recent ones (tied: by percentage).
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([3, 4, 5, 40, 41], 9)


def test_example_engine_queries_draws_of_the_version() -> None:
    module = load_example()
    conn = fake_conn([], [])
    module.predict(conn, None)
    query, params = conn.cursor.return_value.execute.call_args.args
    assert "FROM lotto_draws WHERE version = %s" in query
    assert "LIMIT" not in query
    assert params == ("v5",)


def test_example_engine_recent_frequency_window() -> None:
    module = load_example()
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), None) for ball in range(1, 11)]
    recent: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * module.RECENT_DRAWS
    older: Draws = [(2020, 1, 1, 10, 11, 12, 13, 14, 2)] * (module.RECENT_DRAWS + 1)
    # Draws older than the window ignored by the recent frequency.
    assert module.predict(fake_conn(balls, lucky, recent + older), "Saturday") == ([1, 2, 3, 4, 5], 1)


def test_example_engine_prefers_delayed_balls() -> None:
    module = load_example()
    # Last draw 2026/12/19: 30 days / 10 = 3 gaps, 10 days / 5 = 2, 1 day / 30 = 0.
    delays = {10: ("2026/11/19", 10), 20: ("2026/12/09", 5), 30: ("2026/12/18", 30)}
    balls: Stats = [(ball, float(ball), None, *delays.get(ball, (None, None))) for ball in range(1, 50)]
    lucky: Stats = [(ball, float(ball), None, "2026/12/01" if ball == 2 else None, 9) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, None, None, None, None, None, None)]
    # Most delayed first, then the best percentages.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([10, 20, 47, 48, 49], 2)


def test_example_engine_recent_frequency_before_delay() -> None:
    module = load_example()
    balls: Stats = [(ball, float(ball), None, "2026/01/01" if ball == 10 else None, 10) for ball in range(1, 50)]
    lucky: Stats = [(ball, float(ball), None, "2026/01/01" if ball == 2 else None, 10) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, None, 1)]
    # Recent balls first, then the delayed one.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([1, 2, 3, 4, 10], 1)


def test_example_engine_delay_without_draws() -> None:
    module = load_example()
    balls: Stats = [(ball, float(ball), None, "2000/01/01" if ball == 10 else None, 10) for ball in range(1, 50)]
    # No draw: no reference date, delay ignored.
    assert module.predict(fake_conn(balls, []), "Saturday") == ([45, 46, 47, 48, 49], 1)


def test_example_ball_delay() -> None:
    module = load_example()
    reference = date(*LAST_DRAW)
    stats = module.BallStats
    assert stats(last=date(2026, 11, 19), frequency=10).delay(reference) == 3
    assert stats(last=date(2026, 12, 10), frequency=10).delay(reference) == 0
    assert stats(last=date(2026, 12, 9), frequency=10).delay(reference) == 1
    # Unknown data or reference, last after the reference: neutral.
    assert stats(last=date(2026, 11, 19), frequency=10).delay(None) == 0
    assert stats(last=None, frequency=10).delay(reference) == 0
    assert stats(last=date(2026, 11, 19), frequency=None).delay(reference) == 0
    assert stats(last=date(2026, 11, 19), frequency=0).delay(reference) == 0
    assert stats(last=date(2027, 1, 1), frequency=10).delay(reference) == 0


def test_example_engine_reads_last_and_frequency() -> None:
    module = load_example()
    conn = fake_conn([], [])
    module.predict(conn, None)
    queries = [call.args[0] for call in conn.cursor.return_value.execute.call_args_list]
    assert all("last, frequency" in query for query in queries[:2])
    assert "SELECT year, month, day," in queries[2]


def test_example_engine_prefers_friend_balls() -> None:
    module = load_example()
    balls = [(ball, float(ball), "Saturday" if ball == 10 else None) for ball in range(1, 50)]
    # Recent draws without balls: the old draws (outside the recent window) only count as friends,
    # over all the version draws.
    empty: Draws = [(*LAST_DRAW, None, None, None, None, None, None)] * module.RECENT_DRAWS
    old: Draws = [(2020, 1, 1, 10, 20, 30, None, None, None)] * 2 + [(2020, 1, 1, 10, 20, None, None, None, None)]
    draws: Draws = [*empty, *old, (2019, 1, 1, 20, 40, 45, None, None, 3)]
    conn = fake_conn(balls, [], draws)
    balls_stats = module.get_stats(conn, "balls stats")
    module.get_stats(conn, "lucky stats")
    history = module.draws_history(conn)
    # 10 first (best day), then its best friend 20 (3 draws together, before 30 despite the percentage),
    # then 30 (friend of 10 and 20), then 45, 40 (friends of 20 only, tied: percentage).
    assert module.ranking(module.CLASSIC_BALLS, balls_stats, "Saturday", history)[:5] == [10, 20, 30, 45, 40]
    assert module.predict(fake_conn(balls, [], draws), "Saturday") == ([10, 20, 30, 40, 45], 1)


def test_example_engine_delay_before_friends() -> None:
    module = load_example()
    # Last draw 2026/12/19: 5 delayed 35 gaps, 10 delayed 3 gaps.
    delays = {5: "2026/01/01", 10: "2026/11/19"}
    balls: Stats = [(ball, float(ball), None, delays.get(ball), 10) for ball in range(1, 50)]
    empty: Draws = [(*LAST_DRAW, None, None, None, None, None, None)] * module.RECENT_DRAWS
    draws: Draws = [*empty, (2020, 1, 1, 1, 2, 5, None, None, None)]
    # Delayed balls first (10 before 1, 2, friends of 5), then the friends, then the best percentages.
    assert module.predict(fake_conn(balls, [], draws), "Saturday") == ([1, 2, 5, 10, 49], 1)


def test_example_ranking_friends() -> None:
    module = load_example()
    friends = defaultdict(Counter, {1: Counter({3: 2, 2: 1}), 2: Counter({1: 1}), 3: Counter({1: 2})})
    history = module.DrawsHistory(friends=friends)
    stats = {ball: module.BallStats(percentage=10.0 if ball == 1 else 0.0) for ball in range(1, 5)}
    # 1 (percentage), 3 (best friend of 1), 2 (friend of 1), 4.
    assert module.ranking(range(1, 5), stats, None, history) == [1, 3, 2, 4]
    # Lucky ball (separate drum): friends ignored, percentage then smallest ball.
    assert module.ranking(range(1, 5), stats, None, history, lucky=True) == [1, 2, 3, 4]
