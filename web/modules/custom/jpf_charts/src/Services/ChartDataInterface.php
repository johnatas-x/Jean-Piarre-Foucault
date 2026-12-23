<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the chart data service (stats and predictions results).
 */
interface ChartDataInterface {

  /**
   * Gets the delays of the balls (days since the last outing vs average gap).
   *
   * @param string $table
   *   The stats table (SchemaInterface::LOTTO_STATS_BALLS_TABLE or
   *   SchemaInterface::LOTTO_STATS_LUCKY_TABLE).
   *
   * @return list<array{ball: int, elapsed: int, frequency: int}>
   *   The delays, by ball (balls without frequency skipped).
   */
  public function ballDelays(string $table): array;

  /**
   * Gets the results of the last predictions having a draw.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   * @param int $limit
   *   The maximum number of predictions.
   *
   * @return list<array{draw_id: int, date: int, matches: int, lucky: bool}>
   *   The results (date = draw timestamp at midnight), oldest first.
   */
  public function predictionResults(Versions $version, int $limit): array;

  /**
   * Gets the outings count of the balls.
   *
   * @param string $table
   *   The stats table (SchemaInterface::LOTTO_STATS_BALLS_TABLE or
   *   SchemaInterface::LOTTO_STATS_LUCKY_TABLE).
   *
   * @return list<array{ball: int, count: int}>
   *   The counts, by ball.
   */
  public function ballCounts(string $table): array;

  /**
   * Gets the classic numbers of the draws of a version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return list<list<int>>
   *   The numbers of each complete draw (all the drawn balls of the version).
   */
  public function drawsNumbers(Versions $version): array;

  /**
   * Gets the dated draws of a version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return list<array{date: int, numbers: list<int>, lucky: int}>
   *   The complete draws (date = timestamp at midnight, lucky = lucky or
   *   complementary ball, 0 if none), chronological.
   */
  public function datedDraws(Versions $version): array;

}
