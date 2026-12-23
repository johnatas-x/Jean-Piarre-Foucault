<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the stats filling service.
 */
interface FillStatsInterface {

  /**
   * Separator between days when several days are tied as best day.
   */
  final public const string DAYS_SEPARATOR = ' or ';

  /**
   * Fills the stats of a ball for a version in the database.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   * @param string $type
   *   Balls type.
   * @param int $ball
   *   The ball number.
   */
  public function fillBallStats(Versions $version, string $type, int $ball): void;

}
