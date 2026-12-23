<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

/**
 * Probabilities of random draws (exact values, no simulation).
 */
readonly class Probabilities implements ProbabilitiesInterface {

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function sumProbabilities(int $picked, int $max): array {
    if ($picked < 1 || $picked > $max) {
      return [];
    }

    // Ways to reach each sum with N distinct numbers, numbers added one by
    // one (count descending: each number used once).
    $ways = array_fill(0, $picked + 1, []);
    $ways[0][0] = 1;

    foreach (range(1, $max) as $number) {
      foreach (range(min($number, $picked), 1) as $count) {
        foreach ($ways[$count - 1] as $sum => $total) {
          $ways[$count][$sum + $number] = ($ways[$count][$sum + $number] ?? 0) + $total;
        }
      }
    }

    $sums = $ways[$picked];
    ksort($sums);
    $all = array_sum($sums);

    return array_map(static fn (int $total): float => $total / $all, $sums);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function hypergeometric(int $picked, int $successes, int $max): array {
    if ($picked < 0 || $picked > $max || $successes < 0 || $successes > $max) {
      return [];
    }

    $all = self::combinations($max, $picked);

    return array_map(
      static fn (int $drawn): float => (
        (self::combinations($successes, $drawn) * self::combinations($max - $successes, $picked - $drawn)) / $all
      ),
      range(0, $picked),
    );
  }

  /**
   * Gets the number of combinations of K among N.
   *
   * @param int $total
   *   N.
   * @param int $chosen
   *   K.
   *
   * @return float
   *   The combinations count, 0 if K is out of range.
   */
  private static function combinations(int $total, int $chosen): float {
    if ($chosen < 0 || $chosen > $total) {
      return 0.0;
    }

    $result = 1.0;
    $steps = min($chosen, $total - $chosen);

    // A for loop: a range from 1 to 0 would count down.
    for ($step = 1; $step <= $steps; $step++) {
      $result = ($result * ($total - $step + 1)) / $step;
    }

    return $result;
  }

}
