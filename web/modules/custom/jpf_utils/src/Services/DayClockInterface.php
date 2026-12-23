<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

/**
 * The current day, for the content depending on it (e.g. elapsed days).
 *
 * The day is the one of the request timezone (the user timezone when users
 * can configure it): such content varies by the "timezone" cache context and
 * expires at midnight.
 */
interface DayClockInterface {

  /**
   * Cache context of the content depending on the current day.
   */
  final public const string CACHE_CONTEXT = 'timezone';

  /**
   * Gets today.
   *
   * @return \DateTimeImmutable
   *   Today, at midnight in the request timezone.
   */
  #[\NoDiscard]
  public function today(): \DateTimeImmutable;

  /**
   * Gets the time left until tomorrow.
   *
   * @return int
   *   The number of seconds until midnight (at least 1), i.e. the cache max-age
   *   of the content depending on the current day.
   */
  #[\NoDiscard]
  public function secondsUntilTomorrow(): int;

}
