<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

/**
 * Draws statistics (counts over draws numbers).
 */
readonly class DrawStatistics implements DrawStatisticsInterface {

  /**
   * Number of digits (last digit = number modulo 10).
   */
  public const int DIGITS = 10;

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function sumClasses(array $draws, int $width): array {
    if ($draws === [] || $width < 1) {
      return [];
    }

    $classes = array_map(
      static fn (array $numbers): int => intdiv(array_sum($numbers), $width) * $width,
      $draws,
    );
    $counts = array_count_values($classes);

    return range(min($classes), max($classes), $width)
      |> (static fn (array $bounds): array => array_combine(
        $bounds,
        array_map(static fn (int $bound): int => $counts[$bound] ?? 0, $bounds),
      ));
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function matchingCounts(array $draws, int $picked, callable $condition): array {
    return array_map(
      static fn (array $numbers): int => count(array_filter($numbers, $condition)),
      $draws,
    )
      |> (static fn (array $matches): array => self::countValues($matches, $picked));
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function repeatCounts(array $draws, int $picked): array {
    // Each draw from the second one, compared to the previous draw.
    $repeats = array_map(
      static fn (array $numbers, array $previous): int => count(array_intersect($numbers, $previous)),
      array_slice($draws, 1),
      array_slice($draws, 0, -1),
    );

    return self::countValues($repeats, $picked);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lastDigitCounts(array $numbers): array {
    return array_map(static fn (int $number): int => $number % self::DIGITS, $numbers)
      |> (static fn (array $digits): array => self::countValues($digits, self::DIGITS - 1));
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function rollingOutings(array $draws, int $window, int $step, int $max): array {
    $counts = array_fill(1, $max, 0);
    $samples = [];
    $outings = array_fill(1, $max, []);
    $last = count($draws) - 1;

    foreach ($draws as $index => $numbers) {
      // Sliding window: the entering draw counted, the leaving one removed.
      self::addOutings($counts, $numbers, 1);
      self::addOutings($counts, $draws[$index - $window] ?? [], -1);

      // A point once the window is full, then every $step draws, and the last
      // draw (always shown).
      if ($index < ($window - 1) || ((($index - $window + 1) % max($step, 1)) !== 0 && $index !== $last)) {
        continue;
      }

      $samples[] = $index;

      foreach ($counts as $number => $count) {
        $outings[$number][] = $count;
      }
    }

    return ['samples' => $samples, 'outings' => $outings];
  }

  /**
   * Adds (or removes) the outings of numbers.
   *
   * @param array<int, int> $counts
   *   The outings, keyed by number (numbers out of range ignored).
   * @param list<int> $numbers
   *   The numbers.
   * @param int $delta
   *   The change: 1 to add, -1 to remove.
   */
  private static function addOutings(array &$counts, array $numbers, int $delta): void {
    foreach ($numbers as $number) {
      if (!isset($counts[$number])) {
        continue;
      }

      $counts[$number] += $delta;
    }
  }

  /**
   * Counts the values from 0 to a maximum.
   *
   * @param list<int> $values
   *   The values.
   * @param int $max
   *   The maximum value.
   *
   * @return list<int>
   *   The count of each value from 0 to $max (others ignored).
   */
  private static function countValues(array $values, int $max): array {
    $counts = array_count_values($values);

    return array_map(static fn (int $value): int => $counts[$value] ?? 0, range(0, $max));
  }

}
