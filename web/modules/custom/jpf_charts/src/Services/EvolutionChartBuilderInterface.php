<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the evolution chart builder (outings of a ball over time).
 */
interface EvolutionChartBuilderInterface {

  /**
   * Draws of the rolling window.
   */
  public const int WINDOW = 100;

  /**
   * Draws between two points (about three weeks).
   */
  public const int STEP = 10;

  /**
   * Builds the evolution chart: outings of a ball over the last draws.
   *
   * Ball chosen with a select (one dataset per ball, one visible).
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The render array (select + chart), empty if less draws than the window.
   */
  public function evolutionChart(Versions $version): array;

  /**
   * Builds the evolution chart of the lucky balls (see evolutionChart()).
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return array<string, mixed>
   *   The render array (select + chart), empty if less draws than the window.
   */
  public function luckyEvolutionChart(Versions $version): array;

}
