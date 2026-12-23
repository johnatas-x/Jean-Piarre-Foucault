<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

/**
 * Interface for the draws statistics service (counts over draws numbers).
 */
interface DrawStatisticsInterface {

  /**
   * Counts the draws by class of the sum of their numbers.
   *
   * @param list<list<int>> $draws
   *   The numbers of the draws.
   * @param int $width
   *   The width of the classes.
   *
   * @return array<int, int>
   *   The draws count, keyed by the lower bound of the class (ascending, empty
   *   classes between the first and the last one included).
   */
  public function sumClasses(array $draws, int $width): array;

  /**
   * Counts the draws by number of their numbers matching a condition.
   *
   * @param list<list<int>> $draws
   *   The numbers of the draws.
   * @param int $picked
   *   The drawn numbers count.
   * @param callable(int): bool $condition
   *   The condition on a number.
   *
   * @return list<int>
   *   The draws count having 0 to $picked numbers matching.
   */
  public function matchingCounts(array $draws, int $picked, callable $condition): array;

  /**
   * Counts the draws by number of numbers of the previous draw drawn again.
   *
   * @param list<list<int>> $draws
   *   The numbers of the draws (chronological).
   * @param int $picked
   *   The drawn numbers count.
   *
   * @return list<int>
   *   The draws count (first draw excluded) having 0 to $picked numbers of
   *   the previous draw.
   */
  public function repeatCounts(array $draws, int $picked): array;

  /**
   * Counts the outings by last digit.
   *
   * @param list<int> $numbers
   *   The drawn numbers (all draws).
   *
   * @return list<int>
   *   The outings count of the digits 0 to 9.
   */
  public function lastDigitCounts(array $numbers): array;

  /**
   * Counts the outings of each number over a rolling window of draws.
   *
   * @param list<list<int>> $draws
   *   The numbers of the draws (chronological).
   * @param int $window
   *   The draws count of the window.
   * @param int $step
   *   The draws between two samples (the last draw is always sampled).
   * @param int $max
   *   The highest number (numbers from 1).
   *
   * @return array{samples: list<int>, outings: array<int, list<int>>}
   *   The indexes of the sampled draws, and the outings of each number (keyed
   *   by number) in the window ending at each sampled draw.
   */
  public function rollingOutings(array $draws, int $window, int $step, int $max): array;

}
