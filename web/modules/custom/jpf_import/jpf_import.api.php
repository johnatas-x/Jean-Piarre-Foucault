<?php

/**
 * @file
 * Hooks provided by the jpf_import module.
 */

declare(strict_types=1);

use Drupal\jpf_store\Enum\Versions;

/**
 * Act after new draws have been imported for a version.
 *
 * Invoked by the import cron job, only when at least one new draw is imported.
 *
 * @param \Drupal\jpf_store\Enum\Versions $version
 *   The imported version.
 */
function hook_jpf_import_data_imported(Versions $version): void {
  \Drupal::logger('my_module')->info('New draws imported for ' . $version->value . '.');
}
