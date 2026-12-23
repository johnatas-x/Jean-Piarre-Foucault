<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\jpf_algo\Controller\AlgoController;
use Drupal\jpf_store\Enum\Versions;

/**
 * Hook implementations for jpf_algo.
 */
final readonly class JpfAlgoHooks {

  /**
   * Main menu link of the algorithm pages.
   */
  public const string MENU_LINK = 'jpf_algo.versions.main';

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'jpf_algo_versions' => [
        'variables' => [
          'versions' => [],
        ],
        'template' => 'jpf-algo-versions',
      ],
      'jpf_algo_version' => [
        'variables' => [
          'version' => NULL,
          'end_date' => NULL,
          'prediction' => NULL,
          'form' => NULL,
          // Performance and trend charts, added by jpf_charts (preprocess).
          'performance_chart' => NULL,
          'trend_chart' => NULL,
        ],
        'template' => 'jpf-algo-version',
      ],
    ];
  }

  /**
   * Implements hook_menu_links_discovered_alter().
   */
  #[Hook('menu_links_discovered_alter')]
  public function menuLinksDiscoveredAlter(array &$links): void {
    // One child link per version (not displayed: first level only, as the
    // "Statistics" children) so the version pages keep "Algorithms" in the
    // main menu active trail.
    $parent = $links[self::MENU_LINK] ?? NULL;

    if (!is_array($parent)) {
      return;
    }

    foreach (Versions::cases() as $version) {
      $id = self::MENU_LINK . '.' . $version->value;
      $child = [
        'id' => $id,
        'title' => $version->value,
        'route_name' => AlgoController::VERSION_ROUTE,
        'route_parameters' => ['version' => $version->value],
        'menu_name' => 'main',
        'parent' => self::MENU_LINK,
        'provider' => 'jpf_algo',
      ];
      $links[$id] = $child + $parent;
    }
  }

}
