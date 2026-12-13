<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

/**
 * Defines ultimate_cron global constants for unit tests.
 *
 * CronJobInterface uses them as default parameter values, but they are only
 * defined in ultimate_cron.module, which is not loaded in unit tests.
 */
trait UltimateCronConstantsTrait {

  /**
   * Defines the ultimate_cron log type constants if missing.
   */
  protected static function defineUltimateCronConstants(): void {
    if (!defined('ULTIMATE_CRON_LOG_TYPE_NORMAL')) {
      define('ULTIMATE_CRON_LOG_TYPE_NORMAL', 0);
    }

    if (!defined('ULTIMATE_CRON_LOG_TYPE_ALL')) {
      define('ULTIMATE_CRON_LOG_TYPE_ALL', -1);
    }
  }

}
