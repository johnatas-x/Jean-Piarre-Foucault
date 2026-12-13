<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\jpf_stats\Services\FillStats;
use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for jpf_stats.
 */
final readonly class JpfStatsHooks {

  /**
   * The JpfStatsHooks constructor.
   *
   * @param \Drupal\jpf_stats\Services\FillStatsInterface $fillStats
   *   The stats filling service.
   */
  public function __construct(
    #[Autowire(service: FillStats::class)]
    private FillStatsInterface $fillStats,
  ) {}

  /**
   * Implements hook_jpf_import_data_imported().
   */
  #[Hook('jpf_import_data_imported')]
  public function jpfImportDataImported(Versions $version): void {
    foreach (array_keys(SchemaInterface::LOTTO_STATS_TABLES) as $type) {
      $numbers = $type === 'balls'
        ? Balls::classicNumbers()
        : Balls::luckyNumbers();

      foreach ($numbers as $ball) {
        $this->fillStats->fillBallStats($version, $type, $ball);
      }
    }

    Cache::invalidateTags([SchemaInterface::LOTTO_STATS_CACHE_TAG]);
  }

}
