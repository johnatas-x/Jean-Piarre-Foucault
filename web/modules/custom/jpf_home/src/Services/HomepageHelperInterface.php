<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Services;

/**
 * Interface for homepage helper service.
 */
interface HomepageHelperInterface {

  /**
   * Get last data (balls + lucky).
   *
   * @param string $data_type
   *   The data type (draw, prediction).
   * @param string $property
   *   The entity ID property.
   *
   * @return array{
   *   balls: list<int|null>,
   *   lucky: int|null,
   *   }
   */
  public function getLastData(string $data_type, string $property = 'id'): array;

  /**
   * Get next prediction (balls + lucky).
   *
   * @return array{
   *   balls: list<int|null>,
   *   lucky: int|null,
   *   }
   */
  public function nextPrediction(): array;

  /**
   * Get the date of the last draw.
   *
   * @return int|null
   *   The timestamp (midnight, site timezone), NULL if no draw.
   */
  public function lastDrawTimestamp(): ?int;

  /**
   * Get the date of the next draw (after the last recorded one).
   *
   * @return int|null
   *   The timestamp (midnight, site timezone), NULL if unknown.
   */
  public function nextDrawTimestamp(): ?int;

}
