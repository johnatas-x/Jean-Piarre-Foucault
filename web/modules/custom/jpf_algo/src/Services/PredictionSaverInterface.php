<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Saves the predictions (one per draw).
 */
interface PredictionSaverInterface {

  /**
   * Cache tags invalidated when a prediction is saved.
   */
  public const array CACHE_TAGS = ['homepage_data', 'prediction_list'];

  /**
   * Replaces the prediction of a draw, then invalidates the caches.
   *
   * The delete and the insert run in one transaction.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   * @param int $draw_id
   *   The draw ID.
   * @param list<int> $balls
   *   The classic balls.
   * @param int|null $lucky
   *   The lucky ball.
   * @param array<string, array<string, float>>|null $weights
   *   The weights of the ranking criteria by drum then criterion, NULL if
   *   none (e.g. mock prediction).
   *
   * @throws \Drupal\Core\Database\DatabaseExceptionWrapper
   *   Any error while saving (rolled back), the original one as previous.
   */
  public function save(Versions $version, int $draw_id, array $balls, ?int $lucky, ?array $weights = NULL): void;

}
