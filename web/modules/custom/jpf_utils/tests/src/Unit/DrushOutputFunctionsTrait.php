<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drush\Drush;

/**
 * Loads Drush procedural output functions (e.g. dt()) for unit tests.
 *
 * Drush only includes them during its preflight, so they are unavailable
 * when testing Drush commands outside a Drush bootstrap.
 */
trait DrushOutputFunctionsTrait {

  /**
   * Includes the Drush output.inc file.
   */
  protected static function loadDrushOutputFunctions(): void {
    if (function_exists('dt')) {
      return;
    }

    $drush_path = dirname((string) (new \ReflectionClass(Drush::class))->getFileName(), 2);
    require_once $drush_path . '/includes/output.inc';
  }

}
