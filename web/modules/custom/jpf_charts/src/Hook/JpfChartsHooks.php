<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Attribute\HookDependsOnModule;
use Drupal\jpf_charts\Services\ChartBuilder;
use Drupal\jpf_charts\Services\ChartBuilderInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for jpf_charts.
 */
final readonly class JpfChartsHooks {

  /**
   * The JpfChartsHooks constructor.
   *
   * @param \Drupal\jpf_charts\Services\ChartBuilderInterface $chartBuilder
   *   The chart builder.
   */
  public function __construct(
    #[Autowire(service: ChartBuilder::class)]
    private ChartBuilderInterface $chartBuilder,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'jpf_charts' => [
        'variables' => [
          'charts' => [],
        ],
        'template' => 'jpf-charts',
      ],
      'jpf_charts_select' => [
        'variables' => [
          'id' => NULL,
          'label' => NULL,
          'chart' => NULL,
          'options' => [],
          'selected' => NULL,
        ],
        'template' => 'jpf-charts-select',
      ],
      'jpf_charts_switch' => [
        'variables' => [
          'id' => NULL,
          'label' => NULL,
          'items' => [],
        ],
        'template' => 'jpf-charts-switch',
      ],
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for jpf_algo_version templates.
   */
  #[Hook('preprocess_jpf_algo_version')]
  #[HookDependsOnModule('jpf_algo')]
  public function preprocessJpfAlgoVersion(array &$variables): void {
    $version = is_string($variables['version'] ?? NULL)
      ? Versions::tryFrom($variables['version'])
      : NULL;

    if ($version === NULL) {
      return;
    }

    $variables['performance_chart'] = $this->chartBuilder->performanceChart($version);
    $variables['trend_chart'] = $this->chartBuilder->trendChart($version);
    // The empty charts (no prediction having a draw yet) bubble no metadata.
    $variables['#cache']['tags'][] = SchemaInterface::LOTTO_DRAWS_CACHE_TAG;
  }

}
