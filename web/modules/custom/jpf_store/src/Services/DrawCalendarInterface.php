<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\jpf_utils\Enum\Days;

/**
 * Interface for the draw calendar service (last and next draw dates).
 */
interface DrawCalendarInterface {

  /**
   * Gets the date of the last draw.
   *
   * @return int|null
   *   The timestamp (midnight, site timezone), NULL if no draw.
   */
  public function lastDrawTimestamp(): ?int;

  /**
   * Gets the date of the next draw (after the last recorded one).
   *
   * @return int|null
   *   The timestamp (midnight, site timezone), NULL if unknown.
   */
  public function nextDrawTimestamp(): ?int;

  /**
   * Gets the week day of the next draw (after the last recorded one).
   *
   * @return \Drupal\jpf_utils\Enum\Days|null
   *   The week day, NULL if unknown.
   */
  public function nextDrawDay(): ?Days;

}
