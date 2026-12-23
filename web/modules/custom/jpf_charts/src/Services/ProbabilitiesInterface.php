<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

/**
 * Interface for the probabilities service (random draws, exact values).
 */
interface ProbabilitiesInterface {

  /**
   * Gets the probabilities of the sum of distinct numbers drawn at random.
   *
   * @param int $picked
   *   The drawn numbers count.
   * @param int $max
   *   The highest number (numbers from 1).
   *
   * @return array<int, float>
   *   The probabilities, keyed by sum (ascending).
   */
  public function sumProbabilities(int $picked, int $max): array;

  /**
   * Gets the hypergeometric probabilities (numbers of a subset drawn).
   *
   * @param int $picked
   *   The drawn numbers count.
   * @param int $successes
   *   The numbers count of the subset (e.g. even numbers).
   * @param int $max
   *   The highest number (numbers from 1).
   *
   * @return list<float>
   *   The probabilities of drawing 0 to $picked numbers of the subset.
   */
  public function hypergeometric(int $picked, int $successes, int $max): array;

}
