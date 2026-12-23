<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the chart builder service (Charts render arrays).
 */
interface ChartBuilderInterface {

  /**
   * Charts library.
   */
  public const string LIBRARY = 'chartjs';

  /**
   * Maximum number of predictions in the performance chart.
   *
   * Bars still readable on mobile.
   */
  public const int PREDICTIONS_LIMIT = 30;

  /**
   * Maximum number of predictions in the trend chart.
   */
  public const int TREND_LIMIT = 500;

  /**
   * Predictions of the rolling average of the trend chart.
   */
  public const int TREND_WINDOW = 10;

  /**
   * Builds the delay chart of the balls (elapsed time / average gap).
   *
   * @param string $table
   *   The stats table (SchemaInterface::LOTTO_STATS_BALLS_TABLE or
   *   SchemaInterface::LOTTO_STATS_LUCKY_TABLE).
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no data.
   */
  public function delayChart(string $table): array;

  /**
   * Builds the performance chart of an algorithm (matching numbers vs chance).
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if no prediction having a draw.
   */
  public function performanceChart(Versions $version): array;

  /**
   * Builds the trend chart of an algorithm (rolling average vs chance).
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The chart render array, empty if less predictions than the window.
   */
  public function trendChart(Versions $version): array;

}
