<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the distribution chart builder (outings and draws vs chance).
 */
interface DistributionChartBuilderInterface {

  /**
   * Width of the sums classes.
   */
  public const int SUM_CLASS_WIDTH = 10;

  /**
   * Builds the outings chart of the balls (count vs average).
   *
   * @param string $table
   *   The stats table (SchemaInterface::LOTTO_STATS_BALLS_TABLE or
   *   SchemaInterface::LOTTO_STATS_LUCKY_TABLE).
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no data.
   */
  public function outingsChart(string $table): array;

  /**
   * Builds the chart of the sum of the numbers of the draws vs chance.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no draw.
   */
  public function sumChart(Versions $version): array;

  /**
   * Builds the chart of the even and low numbers per draw vs chance.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no draw.
   */
  public function parityChart(Versions $version): array;

  /**
   * Builds the chart of the numbers of the previous draw drawn again.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if less than two draws.
   */
  public function repeatChart(Versions $version): array;

  /**
   * Builds the chart of the outings by last digit vs chance.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no draw.
   */
  public function lastDigitChart(Versions $version): array;

}
