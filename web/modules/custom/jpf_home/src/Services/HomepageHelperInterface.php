<?php

declare(strict_types=1);

namespace Drupal\jpf_home\Services;

/**
 * Interface for the homepage helper service.
 */
interface HomepageHelperInterface {

  /**
   * Gets the balls and the lucky ball of the last draw, or of its prediction.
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
   *   The balls and the lucky ball, empty without data.
   */
  public function getLastData(string $data_type, string $property = 'id'): array;

  /**
   * Gets the balls and the lucky ball of the next prediction.
   *
   * @return array{
   *   balls: list<int|null>,
   *   lucky: int|null,
   *   }
   *   The balls and the lucky ball, empty without prediction.
   */
  public function nextPrediction(): array;

}
