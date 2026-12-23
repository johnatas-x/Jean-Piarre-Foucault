<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Enum\Days;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Last and next draw dates, from the last recorded draw.
 */
class DrawCalendar implements DrawCalendarInterface {

  /**
   * Date columns of a draw record.
   */
  private const array DATE_PARTS = ['year', 'month', 'day'];

  /**
   * Number of days in a week.
   */
  private const int DAYS_PER_WEEK = 7;

  /*
   * PHPCS is not yet 100% compatible with PHP 8.4, so we are forced to ignore
   * the "Property hooks" as long as they are not supported.
   *
   * phpcs:disable
   */

  /**
   * The last draw date and version, FALSE if no valid draw.
   *
   * @var array{date: \DateTimeImmutable, version: \Drupal\jpf_store\Enum\Versions|null}|false
   */
  protected private(set) array|false $lastDraw {
    get => $this->lastDraw ??= $this->loadLastDraw();
  }

  /*
   * Re-enable PHPCS for the rest of the file.
   *
   * phpcs:enable
   */

  /**
   * The DrawCalendar constructor.
   *
   * @param \Drupal\jpf_store\Services\DatabaseInterface $jpfDatabase
   *   JPF database service.
   */
  public function __construct(
    #[Autowire(service: Database::class)]
    private readonly DatabaseInterface $jpfDatabase,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lastDrawTimestamp(): ?int {
    return $this->lastDraw === FALSE
      ? NULL
      : $this->lastDraw['date']->getTimestamp();
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function nextDrawTimestamp(): ?int {
    return $this->nextDrawDate()?->getTimestamp();
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function nextDrawDay(): ?Days {
    $next_date = $this->nextDrawDate();

    return $next_date === NULL
      ? NULL
      : Days::tryFrom($next_date->format('l'));
  }

  /**
   * Gets the next draw date: first draw day of the version after the last draw.
   *
   * @return \DateTimeImmutable|null
   *   The next draw date (midnight, site timezone), NULL if unknown.
   */
  private function nextDrawDate(): ?\DateTimeImmutable {
    if ($this->lastDraw === FALSE) {
      return NULL;
    }

    $last_date = $this->lastDraw['date'];
    $draw_days = $this->lastDraw['version']?->drawDays() ?? [];

    // Hours beyond 23 roll over to the next days (unlike modify(), it can't
    // throw): midnight on the wall clock, DST change days included.
    return range(1, self::DAYS_PER_WEEK)
      |> (static fn (array $offsets): array => array_map(
        static fn (int $offset): \DateTimeImmutable => $last_date->setTime($offset * 24, 0),
        $offsets,
      ))
      |> (static fn (array $dates): ?\DateTimeImmutable => array_find(
        $dates,
        static fn (\DateTimeImmutable $date): bool => in_array(
          Days::tryFrom($date->format('l')),
          $draw_days,
          TRUE,
        ),
      ));
  }

  /**
   * Loads the last draw date and version.
   *
   * @return array{date: \DateTimeImmutable, version: \Drupal\jpf_store\Enum\Versions|null}|false
   *   The last draw date (midnight, site timezone) and version, FALSE if none.
   */
  private function loadLastDraw(): array|false {
    $record = $this->jpfDatabase->getLastRecord();

    if (!is_array($record)) {
      return FALSE;
    }

    $is_valid_part = static fn (string $part): bool => is_numeric($record[$part] ?? NULL);

    if (!array_all(self::DATE_PARTS, $is_valid_part)) {
      return FALSE;
    }

    // Unlike the \DateTimeImmutable constructor, it can't throw.
    $date = date_create_immutable_from_format('!Y-n-j', sprintf(
      '%d-%d-%d',
      $record['year'],
      $record['month'],
      $record['day'],
    ));

    if ($date === FALSE) {
      return FALSE;
    }

    return [
      'date' => $date,
      'version' => Versions::tryFrom($record['version'] ?? ''),
    ];
  }

}
