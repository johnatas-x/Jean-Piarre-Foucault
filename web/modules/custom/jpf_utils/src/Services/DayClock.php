<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Services;

use Drupal\Component\Datetime\TimeInterface;

/**
 * The current day, from the request time.
 */
final readonly class DayClock implements DayClockInterface {

  /**
   * The DayClock constructor.
   *
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    private TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function today(): \DateTimeImmutable {
    // Exception free API: a timestamp is in UTC, converted to the request
    // timezone (always valid: date_default_timezone_set() rejects others).
    $now = \DateTimeImmutable::createFromTimestamp($this->time->getRequestTime());
    $timezone = timezone_open(date_default_timezone_get());
    $local_now = $timezone instanceof \DateTimeZone
      ? $now->setTimezone($timezone)
      : $now;

    return $local_now->setTime(0, 0);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function secondsUntilTomorrow(): int {
    // Next midnight on the wall clock (24:00 rolls over to the next day,
    // unlike modify() it can't throw): 23 or 25 hours on DST change days.
    return max(1, $this->today()->setTime(24, 0)->getTimestamp() - $this->time->getRequestTime());
  }

}
