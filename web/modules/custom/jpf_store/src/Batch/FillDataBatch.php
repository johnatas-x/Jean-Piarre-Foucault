<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Batch;

use Drupal\Core\Utility\Error;
use Drupal\drush_batch_bar\Batch\BatchBarBase;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;

/**
 * Batch operations of the draws import (fill-lotto-draws-data command).
 */
class FillDataBatch extends BatchBarBase {

  /**
   * The finished success message.
   */
  protected const string SUCCESS_MESSAGE = 'versions imported';

  /**
   * Builds the batch operations of the versions to import.
   *
   * @param array<string> $versions
   *   Versions to import.
   *
   * @return array<int<0, max>, array{
   *   array{class-string, 'process'},
   *   array{\Drupal\jpf_store\Enum\Versions},
   *   }>
   *   The batch operations.
   */
  public static function operations(array $versions): array {
    $operations = [];

    foreach ($versions as $version) {
      $operations[] = [
        [self::class, 'process'],
        [
          Versions::from($version),
        ],
      ];
    }

    return $operations;
  }

  /**
   * Imports the CSV file of a version into the database.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   * @param array<mixed> $context
   *   The batch context.
   */
  public static function process(Versions $version, array &$context): void {
    parent::initProcess($context);

    try {
      \Drupal::service(Database::class)->importCsvFile($version);
      self::incrementSuccess($context);
      $context['message'] = '[OK] ' . $version->filename();
    }
    catch (\Throwable $exception) {
      Error::logException(\Drupal::logger('jpf_store'), $exception);
      self::incrementError($context);
      $context['message'] = '[KO] ' . $exception->getMessage();
    }
  }

}
