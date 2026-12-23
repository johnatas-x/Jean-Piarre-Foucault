<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Batch;

use Drupal\Core\Utility\Error;
use Drupal\drush_batch_bar\Batch\BatchBarBase;
use Drupal\jpf_stats\Services\FillStats;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;

/**
 * Batch operations of the stats filling (fill-lotto-stats command).
 */
class FillStatsBatch extends BatchBarBase {

  /**
   * The finished success message.
   */
  protected const string SUCCESS_MESSAGE = 'stats generated';

  /**
   * Builds the batch operations of a stats type (one per ball).
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   * @param string $type
   *   The balls type.
   *
   * @return array<int<0, max>, array{
   *   array{class-string, 'process'},
   *   array{\Drupal\jpf_store\Enum\Versions, string, int},
   *   }>
   *   The batch operations for the given type.
   */
  public static function operations(Versions $version, string $type): array {
    $operations = [];

    $numbers = $type === 'balls'
      ? Balls::classicNumbers()
      : Balls::luckyNumbers();

    foreach ($numbers as $ball) {
      $operations[] = [
        [self::class, 'process'],
        [
          $version,
          $type,
          $ball,
        ],
      ];
    }

    return $operations;
  }

  /**
   * Generates the stats of a ball in the database.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   * @param string $type
   *   Balls type.
   * @param int $ball
   *   The ball number.
   * @param array<mixed> $context
   *   The batch context.
   */
  public static function process(Versions $version, string $type, int $ball, array &$context): void {
    parent::initProcess($context);

    try {
      \Drupal::service(FillStats::class)->fillBallStats($version, $type, $ball);
      self::incrementSuccess($context);
    }
    catch (\Throwable $exception) {
      Error::logException(\Drupal::logger('jpf_stats'), $exception);
      self::incrementError($context);
      $context['message'] = '[KO] ' . $exception->getMessage();
    }
  }

}
