<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Routing\Attribute\Route;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\jpf_charts\Services\ChartBuilder;
use Drupal\jpf_charts\Services\ChartBuilderInterface;
use Drupal\jpf_charts\Services\DistributionChartBuilder;
use Drupal\jpf_charts\Services\DistributionChartBuilderInterface;
use Drupal\jpf_charts\Services\EvolutionChartBuilder;
use Drupal\jpf_charts\Services\EvolutionChartBuilderInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Statistics charts page (tab of the statistics views).
 */
final class ChartsController implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  /**
   * Route of the charts page.
   */
  public const string ROUTE = 'jpf_charts.stats';

  /**
   * The ChartsController constructor.
   *
   * @param \Drupal\jpf_charts\Services\ChartBuilderInterface $chartBuilder
   *   The chart builder.
   * @param \Drupal\jpf_charts\Services\DistributionChartBuilderInterface $distributionBuilder
   *   The distribution chart builder.
   * @param \Drupal\jpf_charts\Services\EvolutionChartBuilderInterface $evolutionBuilder
   *   The evolution chart builder.
   */
  public function __construct(
    #[Autowire(service: ChartBuilder::class)]
    private readonly ChartBuilderInterface $chartBuilder,
    #[Autowire(service: DistributionChartBuilder::class)]
    private readonly DistributionChartBuilderInterface $distributionBuilder,
    #[Autowire(service: EvolutionChartBuilder::class)]
    private readonly EvolutionChartBuilderInterface $evolutionBuilder,
  ) {}

  /**
   * Builds the charts of the statistics (current version).
   *
   * @return array<string, mixed>
   *   The render array.
   */
  #[Route(
    path: '/lotto-stats-charts',
    name: self::ROUTE,
    requirements: ['_user_is_logged_in' => 'TRUE'],
    title: 'Charts',
  )]
  public function content(): array {
    $charts = [...$this->ballsCharts(), ...$this->drawsCharts(Versions::currentVersion())];

    return [
      '#theme' => 'jpf_charts',
      '#charts' => array_values(array_filter($charts, static fn (array $chart): bool => $chart['chart'] !== [])),
      // Also for the empty charts (no metadata): no stats or draws yet.
      '#cache' => [
        'tags' => [SchemaInterface::LOTTO_STATS_CACHE_TAG, SchemaInterface::LOTTO_DRAWS_CACHE_TAG],
      ],
    ];
  }

  /**
   * Builds the charts of the balls and lucky balls stats (delays, outings).
   *
   * @return list<array{title: \Stringable, description: \Stringable, chart: array<string, mixed>}>
   *   The charts.
   */
  private function ballsCharts(): array {
    return [
      [
        'title' => $this->t('Delays'),
        'description' => $this->t('Time since the last outing divided by the average gap: above 1, the ball is late.'),
        'chart' => $this->switchable(
          'delay',
          $this->chartBuilder->delayChart(SchemaInterface::LOTTO_STATS_BALLS_TABLE),
          $this->chartBuilder->delayChart(SchemaInterface::LOTTO_STATS_LUCKY_TABLE),
        ),
      ],
      [
        'title' => $this->t('Outings'),
        'description' => $this->t('Outings of each ball in the current version, compared to the average.'),
        'chart' => $this->switchable(
          'outings',
          $this->distributionBuilder->outingsChart(SchemaInterface::LOTTO_STATS_BALLS_TABLE),
          $this->distributionBuilder->outingsChart(SchemaInterface::LOTTO_STATS_LUCKY_TABLE),
        ),
      ],
    ];
  }

  /**
   * Builds the charts of the draws of a version compared to chance.
   *
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   The lottery version, NULL if none.
   *
   * @return list<array{title: \Stringable, description: \Stringable, chart: array<string, mixed>}>
   *   The charts.
   */
  private function drawsCharts(?Versions $version): array {
    if ($version === NULL) {
      return [];
    }

    return [
      [
        'title' => $this->t('Evolution'),
        'description' => $this->t('Outings of a ball over the last 100 draws, all along the current version.'),
        'chart' => $this->switchable(
          'evolution',
          $this->evolutionBuilder->evolutionChart($version),
          $this->evolutionBuilder->luckyEvolutionChart($version),
        ),
      ],
      ...$this->distributionCharts($version),
    ];
  }

  /**
   * Builds the charts of the distributions of the draws of a version vs chance.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The lottery version.
   *
   * @return list<array{title: \Stringable, description: \Stringable, chart: array<string, mixed>}>
   *   The charts.
   */
  private function distributionCharts(Versions $version): array {
    return [
      [
        'title' => $this->t('Sum of the numbers'),
        'description' => $this->t('Sum of the numbers of each draw, compared to random draws.'),
        'chart' => $this->distributionBuilder->sumChart($version),
      ],
      [
        'title' => $this->t('Even and low numbers'),
        'description' => $this->t('Even numbers and low numbers (1 to 24) per draw, compared to chance.'),
        'chart' => $this->distributionBuilder->parityChart($version),
      ],
      [
        'title' => $this->t('Numbers of the previous draw'),
        'description' => $this->t('Numbers of each draw already drawn in the previous draw, compared to chance.'),
        'chart' => $this->distributionBuilder->repeatChart($version),
      ],
      [
        'title' => $this->t('Last digits'),
        'description' => $this->t('Outings by last digit vs chance (4 numbers end with 0, 5 with each other digit).'),
        'chart' => $this->distributionBuilder->lastDigitChart($version),
      ],
    ];
  }

  /**
   * Builds the tabs of the balls and lucky balls charts (one visible).
   *
   * @param string $id
   *   The tabs ID suffix.
   * @param array<string, mixed> $balls
   *   The balls chart (empty if none).
   * @param array<string, mixed> $lucky
   *   The lucky balls chart (empty if none).
   *
   * @return array<string, mixed>
   *   The render array: tabs, the only chart, or empty if none.
   */
  private function switchable(string $id, array $balls, array $lucky): array {
    $items = [
      'balls' => ['label' => $this->t('Balls'), 'content' => $balls],
      'lucky' => ['label' => $this->t('Lucky balls'), 'content' => $lucky],
    ]
      |> (static fn (array $tabs): array => array_filter(
        $tabs,
        static fn (array $tab): bool => $tab['content'] !== [],
      ));

    if (count($items) <= 1) {
      return array_first($items)['content'] ?? [];
    }

    return [
      '#theme' => 'jpf_charts_switch',
      '#id' => 'jpf-charts-' . $id,
      '#label' => $this->t('Balls type'),
      '#items' => $items,
      '#attached' => ['library' => ['jpf_charts/charts']],
    ];
  }

}
