<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Evolution chart builder: outings of a ball over time.
 *
 * Charts render arrays, see ChartRenderTrait; the select is handled by
 * assets/js/jpf-charts.js.
 */
class EvolutionChartBuilder implements EvolutionChartBuilderInterface {

  use ChartRenderTrait;
  use StringTranslationTrait;

  /**
   * Decimals of the displayed values.
   */
  private const int PRECISION = 1;

  /**
   * The EvolutionChartBuilder constructor.
   *
   * @param \Drupal\jpf_charts\Services\ChartDataInterface $chartData
   *   The chart data service.
   * @param \Drupal\jpf_charts\Services\DrawStatisticsInterface $drawStatistics
   *   The draws statistics service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   */
  public function __construct(
    #[Autowire(service: ChartData::class)]
    private readonly ChartDataInterface $chartData,
    #[Autowire(service: DrawStatistics::class)]
    private readonly DrawStatisticsInterface $drawStatistics,
    private readonly DateFormatterInterface $dateFormatter,
    TranslationInterface $string_translation,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function evolutionChart(Versions $version): array {
    $draws = $this->chartData->datedDraws($version);

    return $this->evolution($draws, array_column($draws, 'numbers'), [
      'id' => 'jpf-charts-evolution-' . $version->value,
      'title' => $this->t('Evolution of a ball'),
      'label' => $this->t('Ball'),
      'role' => 'ball',
      'max' => Balls::BALL_MAX,
      'drawn' => $version->drawnBalls(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function luckyEvolutionChart(Versions $version): array {
    $draws = $this->chartData->datedDraws($version);
    $lucky_balls = array_map(static fn (array $draw): array => array_filter([$draw['lucky']]), $draws);

    return $this->evolution($draws, $lucky_balls, [
      'id' => 'jpf-charts-lucky-evolution-' . $version->value,
      'title' => $this->t('Evolution of a lucky ball'),
      'label' => $this->t('Lucky ball'),
      'role' => 'lucky',
      'max' => Balls::LUCKY_MAX,
      'drawn' => 1,
    ]);
  }

  /**
   * Builds an evolution chart and its select.
   *
   * @param list<array{date: int, numbers: list<int>, lucky: int}> $draws
   *   The dated draws.
   * @param list<array<int>> $numbers
   *   The numbers of each draw to count.
   * @param array{id: string, title: \Stringable, label: \Stringable, role: string, max: int, drawn: int} $spec
   *   The chart ID, title, select label, series role, highest number and
   *   numbers drawn per draw.
   *
   * @return array<string, mixed>
   *   The render array (select + chart), empty if less draws than the window.
   */
  private function evolution(array $draws, array $numbers, array $spec): array {
    if (count($draws) < self::WINDOW) {
      return [];
    }

    $rolling = $this->drawStatistics->rollingOutings(
      array_map(array_values(...), $numbers),
      self::WINDOW,
      self::STEP,
      $spec['max'],
    );
    $dates = array_map(fn (int $index): string => $this->dateFormatter->format(
      $draws[$index]['date'],
      'custom',
      'd/m/Y',
    ), $rolling['samples']);
    $selected = self::mostDrawn($rolling['outings']);

    return [
      'select' => [
        '#theme' => 'jpf_charts_select',
        '#id' => $spec['id'] . '-ball',
        '#label' => $spec['label'],
        '#chart' => $spec['id'],
        '#options' => array_keys($rolling['outings']),
        '#selected' => $selected,
        '#attached' => ['library' => ['jpf_charts/charts']],
      ],
      'chart' => $this->linesChart($spec, $rolling['outings'], $dates, $selected),
    ];
  }

  /**
   * Builds the lines chart (one line per ball, the selected one visible).
   *
   * @param array{id: string, title: \Stringable, label: \Stringable, role: string, max: int, drawn: int} $spec
   *   The chart specification (see evolution()).
   * @param array<int, list<int>> $outings
   *   The outings of each ball, keyed by ball.
   * @param list<string> $dates
   *   The dates of the points.
   * @param int $selected
   *   The visible ball.
   *
   * @return array<string, mixed>
   *   The chart render array.
   */
  private function linesChart(array $spec, array $outings, array $dates, int $selected): array {
    $chance = round((self::WINDOW * $spec['drawn']) / $spec['max'], self::PRECISION);
    $y_title = $this->t('Outings over the last @count draws', ['@count' => self::WINDOW]);

    $chart = $this->chart(
      $spec['id'],
      $spec['title'],
      $this->ballsSeries($outings, $selected, $spec['role'])
      + [
        'xaxis' => self::axis('chart_xaxis', $this->t('Draw'), ['#labels' => $dates]),
        'yaxis' => self::axis('chart_yaxis', $y_title, [
          '#min' => 0,
          '#plot_lines' => [self::plotLine($chance, (string) $this->t('Chance: @value', ['@value' => $chance]))],
        ]),
      ],
      ['muted'],
    );
    // One series per ball: the data table would have thousands of cells.
    $chart = ['#id' => $spec['id'], '#chart_type' => 'line', '#accessible_table' => 'disabled'] + $chart;
    // Computed from the draws.
    $chart['#cache'] = ['tags' => [SchemaInterface::LOTTO_DRAWS_CACHE_TAG]];

    return $chart;
  }

  /**
   * Builds one series per ball, the selected one visible.
   *
   * Series before the axes: Charts merges the raw options of each child into
   * the categories, the x axis resets them.
   *
   * @param array<int, list<int>> $outings
   *   The outings of each ball, keyed by ball.
   * @param int $selected
   *   The visible ball.
   * @param string $role
   *   The series role (ball or lucky).
   *
   * @return array<string, array<string, mixed>>
   *   The series render arrays.
   */
  private function ballsSeries(array $outings, int $selected, string $role): array {
    $series = [];

    foreach ($outings as $ball => $data) {
      $series['series_' . $ball] = [
        '#type' => 'chart_data',
        '#title' => $this->t('Ball @ball', ['@ball' => $ball]),
        '#data' => $data,
        '#raw_options' => [
          'jpfRole' => $role,
          'hidden' => $ball !== $selected,
          'pointRadius' => 0,
        ],
      ];
    }

    return $series;
  }

  /**
   * Gets the ball most drawn in the last window (default ball).
   *
   * @param array<int, list<int>> $outings
   *   The outings of each ball, keyed by ball.
   *
   * @return int
   *   The ball.
   */
  private static function mostDrawn(array $outings): int {
    $last_outings = array_map(static fn (array $values): int => array_last($values) ?? 0, $outings);
    arsort($last_outings);

    return (int) array_key_first($last_outings);
  }

}
