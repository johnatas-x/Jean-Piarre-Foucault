import importlib.machinery
import importlib.util
from collections import Counter, defaultdict
from datetime import date
from math import exp
from pathlib import Path
from types import ModuleType
from typing import Any
from unittest.mock import ANY, MagicMock

import numpy as np
import pytest

from versions import VERSION_PATTERN, load_engines

EXAMPLE = Path(__file__).resolve().parent.parent / "versions" / "v5.py.example"


def load_example(*, ranking_only: bool = False) -> ModuleType:
    """ranking_only: levels 1-5, the best ranked balls (combination filters of level 6 and weights of levels 7-8
    disabled).
    """
    loader = importlib.machinery.SourceFileLoader("v5_example", str(EXAMPLE))
    spec = importlib.util.spec_from_loader(loader.name, loader)
    assert spec
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    if ranking_only:
        module.combination = lambda ordered, _sums: sorted(ordered[: module.DRAWN_BALLS])
        # Nothing learned: all weights 0.
        module.LEARNING_RATE = 0.0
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


def history_of(module: ModuleType, draws: Draws) -> Any:
    """Draws history replayed by the engine (draws query only)."""
    conn = MagicMock()
    conn.cursor.return_value.fetchall.return_value = draws
    return module.draws_history(conn)


def test_version_pattern() -> None:
    assert all(VERSION_PATTERN.match(name) for name in ("v1", "v5", "v10"))
    assert not any(VERSION_PATTERN.match(name) for name in ("v0", "v", "v5_old", "helpers", "V5"))


def test_engines_expose_predict() -> None:
    for engine in load_engines().values():
        assert callable(engine.predict)


def test_example_engine_picks_best_balls() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, 10.0 - ball, None) for ball in range(1, 11)]
    assert module.predict(fake_conn(balls, lucky), "Saturday") == ([45, 46, 47, 48, 49], 1, ANY)


def test_example_engine_ties_and_missing_stats() -> None:
    module = load_example(ranking_only=True)
    assert module.predict(fake_conn([], []), "Saturday") == ([1, 2, 3, 4, 5], 1, ANY)


def test_example_engine_ignores_null_percentages() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, None if ball > 40 else float(ball), None) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, [(3, None, "Saturday"), (2, 1.0, None)]), "Saturday") == (
        [36, 37, 38, 39, 40],
        2,
        ANY,
    )


def test_example_engine_prefers_best_day() -> None:
    module = load_example(ranking_only=True)
    best_days = {3: "Saturday", 7: "Monday or Saturday", 12: "Monday", 20: "Saturday or Wednesday"}
    balls = [(ball, float(ball), best_days.get(ball)) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 2 else None) for ball in range(1, 11)]
    # Saturday balls first (by percentage), then the best percentages.
    assert module.predict(fake_conn(balls, lucky), "Saturday") == ([3, 7, 20, 48, 49], 2, ANY)


def test_example_engine_best_day_on_other_day() -> None:
    module = load_example(ranking_only=True)
    best_days = {3: "Saturday", 7: "Monday or Saturday", 12: "Monday"}
    balls = [(ball, float(ball), best_days.get(ball)) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, []), "Monday") == ([7, 12, 47, 48, 49], 1, ANY)


def test_example_engine_without_draw_day() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, float(ball), "Saturday" if ball < 6 else None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 1 else None) for ball in range(1, 11)]
    # Unknown draw day: level 1 behaviour.
    assert module.predict(fake_conn(balls, lucky), None) == ([45, 46, 47, 48, 49], 10, ANY)


def test_example_engine_prefers_recent_frequency() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), None) for ball in range(1, 11)]
    draws: Draws = [
        (*LAST_DRAW, 1, 2, 3, 4, 5, 3),
        (*LAST_DRAW, 1, 2, 3, 6, 7, 3),
        (*LAST_DRAW, 1, 2, 8, 9, None, None),
    ]
    # Most drawn recently first (1, 2: 3 times; 3: twice), then among the balls drawn once the friends
    # of 1, 2, 3 (4…7: 3 times, 8, 9: twice), then the best percentages.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([1, 2, 3, 6, 7], 3, ANY)


def test_example_engine_best_day_before_recent_frequency() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, float(ball), "Saturday" if ball in {40, 41} else None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), "Saturday" if ball == 9 else None) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * 2
    # Draw day balls first, then the recent ones (tied: by percentage).
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([3, 4, 5, 40, 41], 9, ANY)


def test_example_engine_queries_draws_of_the_version() -> None:
    module = load_example()
    conn = fake_conn([], [])
    module.predict(conn, None)
    query, params = conn.cursor.return_value.execute.call_args.args
    assert "FROM lotto_draws WHERE version = %s" in query
    assert "LIMIT" not in query
    assert params == ("v5",)


def test_example_engine_recent_frequency_window() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    lucky = [(ball, float(ball), None) for ball in range(1, 11)]
    recent: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * module.RECENT_DRAWS
    older: Draws = [(2020, 1, 1, 10, 11, 12, 13, 14, 2)] * (module.RECENT_DRAWS + 1)
    # Draws older than the window ignored by the recent frequency.
    assert module.predict(fake_conn(balls, lucky, recent + older), "Saturday") == ([1, 2, 3, 4, 5], 1, ANY)


def test_example_engine_prefers_delayed_balls() -> None:
    module = load_example(ranking_only=True)
    # Last draw 2026/12/19: 30 days / 10 = 3 gaps, 10 days / 5 = 2, 1 day / 30 = 0.
    delays = {10: ("2026/11/19", 10), 20: ("2026/12/09", 5), 30: ("2026/12/18", 30)}
    balls: Stats = [(ball, float(ball), None, *delays.get(ball, (None, None))) for ball in range(1, 50)]
    lucky: Stats = [(ball, float(ball), None, "2026/12/01" if ball == 2 else None, 9) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, None, None, None, None, None, None)]
    # Most delayed first, then the best percentages.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([10, 20, 47, 48, 49], 2, ANY)


def test_example_engine_recent_frequency_before_delay() -> None:
    module = load_example(ranking_only=True)
    balls: Stats = [(ball, float(ball), None, "2026/01/01" if ball == 10 else None, 10) for ball in range(1, 50)]
    lucky: Stats = [(ball, float(ball), None, "2026/01/01" if ball == 2 else None, 10) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, None, 1)]
    # Recent balls first, then the delayed one.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([1, 2, 3, 4, 10], 1, ANY)


def test_example_engine_delay_without_draws() -> None:
    module = load_example(ranking_only=True)
    balls: Stats = [(ball, float(ball), None, "2000/01/01" if ball == 10 else None, 10) for ball in range(1, 50)]
    # No draw: no reference date, delay ignored.
    assert module.predict(fake_conn(balls, []), "Saturday") == ([45, 46, 47, 48, 49], 1, ANY)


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
    module = load_example(ranking_only=True)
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
    assert module.predict(fake_conn(balls, [], draws), "Saturday") == ([10, 20, 30, 40, 45], 1, ANY)


def test_example_engine_delay_before_friends() -> None:
    module = load_example(ranking_only=True)
    # Last draw 2026/12/19: 5 delayed 35 gaps, 10 delayed 3 gaps.
    delays = {5: "2026/01/01", 10: "2026/11/19"}
    balls: Stats = [(ball, float(ball), None, delays.get(ball), 10) for ball in range(1, 50)]
    empty: Draws = [(*LAST_DRAW, None, None, None, None, None, None)] * module.RECENT_DRAWS
    draws: Draws = [*empty, (2020, 1, 1, 1, 2, 5, None, None, None)]
    # Delayed balls first (10 before 1, 2, friends of 5), then the friends, then the best percentages.
    assert module.predict(fake_conn(balls, [], draws), "Saturday") == ([1, 2, 5, 10, 49], 1, ANY)


def test_example_ranking_friends() -> None:
    module = load_example()
    friends = defaultdict(Counter, {1: Counter({3: 2, 2: 1}), 2: Counter({1: 1}), 3: Counter({1: 2})})
    history = module.DrawsHistory(friends=friends)
    stats = {ball: module.BallStats(percentage=10.0 if ball == 1 else 0.0) for ball in range(1, 5)}
    # 1 (percentage), 3 (best friend of 1), 2 (friend of 1), 4.
    assert module.ranking(range(1, 5), stats, None, history) == [1, 3, 2, 4]
    # Lucky ball (separate drum): friends ignored, percentage then smallest ball.
    assert module.ranking(range(1, 5), stats, None, history, lucky=True) == [1, 2, 3, 4]


def test_example_draws_history_sums() -> None:
    module = load_example()
    draws: Draws = [
        (*LAST_DRAW, 1, 2, 3, 4, 5, 1),
        (*LAST_DRAW, 10, 20, None, None, None, 2),
        (2020, 1, 1, 6, 7, 8, 9, 49, 3),
    ]
    # Oldest draw first, incomplete draws ignored.
    assert history_of(module, draws).sums == [79, 15]


def test_example_sum_range() -> None:
    module = load_example()
    assert module.sum_range(list(range(101))) == (20, 80)
    assert module.sum_range([15, 40]) == (20, 35)
    # Not enough draws: no range.
    assert module.sum_range([15]) is None
    assert module.sum_range([]) is None


def test_example_is_balanced() -> None:
    module = load_example()
    assert module.is_balanced([1, 2, 30, 31, 40])
    assert module.is_balanced([1, 2, 3, 30, 41])
    # 1 even, 4 even, 1 low, 4 low.
    assert not module.is_balanced([1, 3, 5, 31, 40])
    assert not module.is_balanced([2, 4, 6, 30, 41])
    assert not module.is_balanced([1, 30, 41, 42, 43])
    assert not module.is_balanced([1, 2, 3, 4, 41])


def test_example_combination_best_ranks() -> None:
    module = load_example()
    ordered = [45, 46, 47, 48, 49, *range(1, 45)]
    # 2 low balls needed: the 2 best ranked ones with the 3 best high balls.
    assert module.combination(ordered, None) == [1, 2, 45, 46, 47]
    # 3 high balls too high for the sum: 2 high and 3 low balls.
    assert module.combination(ordered, (60, 100)) == [1, 2, 3, 45, 46]


def test_example_combination_widens_pool() -> None:
    module = load_example()
    # Low balls only in the first 10: high balls of the pool of 12.
    ordered = [*range(1, 11), 30, 31, *range(11, 30), *range(32, 50)]
    assert module.combination(ordered, None) == [1, 2, 3, 30, 31]


def test_example_combination_fallbacks() -> None:
    module = load_example()
    ordered = list(range(1, 50))
    # Low balls only in the pool of 15: balance relaxed, smallest rank positions then best ranks first.
    assert module.combination(ordered, (20, 30)) == [1, 2, 3, 4, 10]
    # Nothing in the range: best ranked balls.
    assert module.combination(ordered, (500, 600)) == [1, 2, 3, 4, 5]
    assert module.combination([3, 1, 2], None) == [1, 2, 3]


def test_example_engine_balances_combination() -> None:
    module = load_example()
    balls = [(ball, float(ball), None) for ball in range(1, 50)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, None), (*LAST_DRAW, 6, 7, 8, 9, 10, None)]
    # Ranking 10, 9…6 (friends), 5…1, then 49, 48… Sums 15 and 40: range 20-35, no balanced combination
    # in it (high balls too high): best ranks with a sum in the range.
    assert module.predict(fake_conn(balls, [], draws), "Saturday") == ([1, 7, 8, 9, 10], 1, ANY)
    # Without draws: balance only (ranking 1, 49…37, 20: second low ball in the pool of 15).
    percentages = {1: 100.0, 20: 36.5}
    balls = [(ball, percentages.get(ball, float(ball)), None) for ball in range(1, 50)]
    assert module.predict(fake_conn(balls, []), "Saturday") == ([1, 20, 47, 48, 49], 1, ANY)


def test_example_drum_stats() -> None:
    module = load_example()
    drum = module.Drum()
    # Monday, Wednesday, Saturday.
    drum.add(date(2026, 12, 14), [1, 2])
    drum.add(date(2026, 12, 16), [1, 3])
    drum.add(date(2026, 12, 19), [1, 2])
    stats = module.BallStats
    # Tied on every draw day: no best day; 5 days / 2 gaps = 2.5, rounded half up like PHP.
    assert drum.stats(1) == stats(100.0, frozenset(), date(2026, 12, 19), 3)
    assert drum.stats(2) == stats(200 / 3, frozenset({"Monday", "Saturday"}), date(2026, 12, 19), 5)
    assert drum.stats(3) == stats(100 / 3, frozenset({"Wednesday"}), date(2026, 12, 16), None)
    assert drum.stats(4) == stats()
    assert drum.friendship(1, [2, 3]) == 3
    assert drum.friendship(2, [3]) == 0


def test_example_drum_recent_window() -> None:
    module = load_example()
    drum = module.Drum()
    for _ in range(module.RECENT_DRAWS):
        drum.add(date(*LAST_DRAW), [1])
    drum.add(date(*LAST_DRAW), [2])
    # Oldest draw out of the window.
    assert (drum.recent[1], drum.recent[2], drum.counts[1]) == (module.RECENT_DRAWS - 1, 1, module.RECENT_DRAWS)


def test_example_duels() -> None:
    module = load_example()
    classic, lucky = module.Drum(), module.Drum()
    for draw_date, balls, lucky_ball in (
        (date(2026, 12, 14), [1, 2, 3, 4, 5], 3),
        (date(2026, 12, 16), [1, 2, 3, 4, 6], 3),
    ):
        classic.add(draw_date, balls)
        lucky.add(draw_date, [lucky_ball])
    reference = date(2026, 12, 16)
    duels = module.duels(classic, module.CLASSIC_BALLS, [1, 2, 3, 4, 5], "Saturday", reference)
    # Each drawn ball against the 44 undrawn ones (6…49), criterion by criterion.
    assert duels.shape == (5, 44, 5)
    # No ball released the most on Saturday, no delay: ties.
    assert not duels[..., [0, 2]].any()
    # Recent outings, friends and percentage: 1-4 ranked first, just above 6 (drawn once, friend of 1-4),
    # far above the other balls (tied).
    assert duels[0, 0].tolist() == pytest.approx([0, 1 / 44, 0, 1 / 44, 1 / 44])
    assert duels[0, 1:] == pytest.approx(np.array([[0, 23 / 44, 0, 23 / 44, 23 / 44]] * 43))
    # 5 ties with 6.
    assert duels[4, 0].tolist() == [0, 0, 0, 0, 0]
    assert duels[4, 1].tolist() == pytest.approx([0, 22.5 / 44, 0, 22.5 / 44, 22.5 / 44])
    # Lucky ball: no friends (drawn alone).
    duels = module.duels(lucky, module.LUCKY_BALLS, [3], "Saturday", reference)
    assert duels == pytest.approx(np.array([[[0, 5 / 9, 0, 0, 5 / 9]] * 9]))


def test_example_learn() -> None:
    module = load_example()
    # From 0: half the learning rate times the average rank gap (edge over chance), never negative.
    duels = np.array([[[1.0, 0.0, -1.0, 0.5, 0.0], [1.0, 0.0, -1.0, -0.5, 0.0]]])
    assert module.learn(np.zeros(5), duels).tolist() == [0.125, 0.0, 0.0, 0.0, 0.0]
    # Duels already won by the weights count less (logistic loss).
    error = 1 / (1 + exp(2))
    weights = module.learn(np.array([1.0, 0.0, 0.0, 0.0, 0.0]), np.array([[[2.0, 1.0, 0.0, 0.0, 0.0]]]))
    assert weights.tolist() == pytest.approx([1 + 0.5 * error, 0.25 * error, 0.0, 0.0, 0.0])
    # Huge margins without overflow: duel won, no step; duel lost, full step.
    weights = np.array([1000.0, 0.0, 0.0, 0.0, 0.0])
    assert module.learn(weights, np.array([[[1.0, 0.0, 0.0, 0.0, 0.0]]])).tolist() == [1000.0, 0.0, 0.0, 0.0, 0.0]
    assert module.learn(weights, np.array([[[-1.0, 0.0, 0.0, 0.0, 0.0]]])).tolist() == [999.75, 0.0, 0.0, 0.0, 0.0]
    # No duel: unchanged.
    assert module.learn(weights, np.empty((1, 0, 5))) is weights


def test_example_learn_follows_recent_duels() -> None:
    module = load_example()
    day_wins = np.array([[[0.5, 0.0, -0.5, 0.0, 0.0]]])
    weights = np.zeros(5)
    for _ in range(30):
        weights = module.learn(weights, day_wins)
    assert module.normalized(weights) == module.Weights(day=1.0)
    # As many duels then won by the delay against the best day: even on average (level 7), the constant step
    # follows the recent duels.
    for _ in range(30):
        weights = module.learn(weights, -day_wins)
    assert module.normalized(weights) == module.Weights(delay=1.0)


def test_example_normalized() -> None:
    module = load_example()
    assert module.normalized(np.array([1.0, 0.0, 3.0, 0.0, 0.0])) == module.Weights(day=0.25, delay=0.75)
    # Nothing learned: level 6 ranking.
    assert module.normalized(np.zeros(5)) == module.Weights()


def test_example_draws_history_weights() -> None:
    module = load_example()
    warmup: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * module.WARMUP_DRAWS
    # Draws of the warm-up not learned.
    assert history_of(module, warmup).weights == module.Weights()
    # Same draw again: the balls drawn recently, together and the most win every duel (single draw day
    # and date: no best day nor delay), same first step from 0.
    history = history_of(module, [(*LAST_DRAW, 1, 2, 3, 4, 5, 1), *warmup])
    assert history.weights == pytest.approx(module.Weights(recent=1 / 3, friends=1 / 3, percentage=1 / 3))
    assert history.lucky_weights == module.Weights(recent=0.5, percentage=0.5)


def test_example_draws_history_weights_without_look_ahead() -> None:
    module = load_example()
    warmup: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * module.WARMUP_DRAWS
    # Balls never drawn before: learned with the previous draws only, they lose or tie every duel.
    history = history_of(module, [(*LAST_DRAW, 6, 7, 8, 9, 10, 2), *warmup])
    assert (history.weights, history.lucky_weights) == (module.Weights(), module.Weights())
    # Incomplete draw: not learned.
    history = history_of(module, [(*LAST_DRAW, 1, 2, 3, None, None, None), *warmup])
    assert (history.weights, history.lucky_weights) == (module.Weights(), module.Weights())


def test_example_percentiles() -> None:
    module = load_example()
    # Balls (rows) by criterion (columns): tied balls share the middle of their ranks.
    values = np.array([[10, 1, 3], [20, 0, 3], [20, 0, 3], [30, 0, 3], [40, 0, 3]], dtype=float)
    assert module.percentiles(values).tolist() == [
        [0.0, 1.0, 0.5],
        [0.375, 0.375, 0.5],
        [0.375, 0.375, 0.5],
        [0.75, 0.375, 0.5],
        [1.0, 0.375, 0.5],
    ]
    # Independent sets of balls (leading dimension).
    assert module.percentiles(np.array([[[1.0], [2.0]], [[2.0], [2.0]]])).tolist() == [[[0.0], [1.0]], [[0.5], [0.5]]]
    # Single ball: 0.5; no ball: no rank.
    assert module.percentiles(np.array([[1.0, 7.0]])).tolist() == [[0.5, 0.5]]
    assert module.percentiles(np.empty((0, 5))).shape == (0, 5)


def test_example_weighted() -> None:
    module = load_example()
    criteria = module.Criteria
    candidates = {1: criteria(True, 0, 0, 0, 1.0), 2: criteria(False, 2, 0, 0, 3.0), 3: criteria(False, 1, 0, 0, 2.0)}
    assert module.weighted(candidates, module.Weights()) == {1: 0.0, 2: 0.0, 3: 0.0}
    # Percentile ranks: day 1, 0.25, 0.25; recent 0, 1, 0.5.
    assert module.weighted(candidates, module.Weights(day=0.5, recent=0.5)) == {1: 0.5, 2: 0.625, 3: 0.375}


def test_example_ranking_weighted() -> None:
    module = load_example()
    best_days = {1: frozenset({"Saturday"})}
    percentages = {1: 1.0, 2: 4.0, 3: 3.0, 4: 2.0}
    stats = {ball: module.BallStats(percentages[ball], best_days.get(ball, frozenset())) for ball in range(1, 5)}
    recent = Counter({4: 1})

    def ranking(weights: Any) -> list[int]:
        return module.ranking(range(1, 5), stats, "Saturday", module.DrawsHistory(classic=recent, weights=weights))

    # No weight: level 6 ranking (draw day, recent outings, percentage).
    assert ranking(module.Weights()) == [1, 4, 2, 3]
    assert ranking(module.Weights(percentage=1.0)) == [2, 3, 4, 1]
    # Ties: level 6 ranking.
    assert ranking(module.Weights(recent=1.0)) == [4, 1, 2, 3]
    # Separate weights for the lucky ball.
    history = module.DrawsHistory(lucky=recent, weights=module.Weights(percentage=1.0))
    assert module.ranking(range(1, 5), stats, "Saturday", history, lucky=True) == [1, 4, 2, 3]
    history = module.DrawsHistory(lucky=recent, lucky_weights=module.Weights(percentage=1.0))
    assert module.ranking(range(1, 5), stats, "Saturday", history, lucky=True) == [2, 3, 4, 1]


def test_example_engine_weighted_ranking() -> None:
    module = load_example(ranking_only=True)
    balls = [(ball, 10.0, "Saturday" if ball > 44 else None) for ball in range(1, 50)]
    lucky = [(ball, 10.0, "Saturday" if ball == 10 else None) for ball in range(1, 11)]
    draws: Draws = [(*LAST_DRAW, 1, 2, 3, 4, 5, 1)] * (module.WARMUP_DRAWS + 1)
    # Level 6 ranking: the balls of the draw day first.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == ([45, 46, 47, 48, 49], 10, ANY)
    # Weights learned from the last draw (recent outings, friends, percentage): the balls drawn every time first.
    module = load_example()
    module.combination = lambda ordered, _sums: sorted(ordered[: module.DRAWN_BALLS])
    third = pytest.approx(1 / 3)
    # Returned by drum, no friends for the lucky ball.
    assert module.predict(fake_conn(balls, lucky, draws), "Saturday") == (
        [1, 2, 3, 4, 5],
        1,
        {
            "balls": {"day": 0.0, "recent": third, "delay": 0.0, "friends": third, "percentage": third},
            "lucky": {"day": 0.0, "recent": 0.5, "delay": 0.0, "percentage": 0.5},
        },
    )
