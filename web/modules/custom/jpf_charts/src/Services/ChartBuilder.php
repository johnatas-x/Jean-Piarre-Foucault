<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\jpf_charts\Enum\PredictionResult;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Services\DayClock;
use Drupal\jpf_utils\Services\DayClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chart builder of the delays and predictions performance.
 *
 * Charts render arrays, see ChartRenderTrait.
 */
class ChartBuilder implements ChartBuilderInterface {

  use ChartRenderTrait;
  use StringTranslationTrait;

  /**
   * Minimum bar length (pixels).
   */
  private const int MIN_BAR_LENGTH = 3;

  /**
   * Decimals of the displayed values.
   */
  private const int PRECISION = 2;

  /**
   * The ChartBuilder constructor.
   *
   * @param \Drupal\jpf_charts\Services\ChartDataInterface $chartData
   *   The chart data service.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   * @param \Drupal\jpf_utils\Services\DayClockInterface $dayClock
   *   The current day.
   */
  public function __construct(
    #[Autowire(service: ChartData::class)]
    private readonly ChartDataInterface $chartData,
    private readonly DateFormatterInterface $dateFormatter,
    TranslationInterface $string_translation,
    #[Autowire(service: DayClock::class)]
    private readonly DayClockInterface $dayClock,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function delayChart(string $table): array {
    $delays = $this->chartData->ballDelays($table);

    if ($delays === []) {
      return [];
    }

    $texts = $this->delayTexts($table);
    $balls = array_map(static fn (array $delay): string => (string) $delay['ball'], $delays);

    $chart = $this->chart(
      'jpf_charts_delay_' . $table,
      $texts['title'],
      [
        'series' => $this->delaySeries($delays, $texts['role']),
        // Accessible table: the values of the tooltips.
        'series_elapsed' => self::tableSeries(
          $this->t('Days since the last outing'),
          array_column($delays, 'elapsed'),
        ),
        'series_frequency' => self::tableSeries($this->t('Average gap (days)'), array_column($delays, 'frequency')),
        'xaxis' => self::axis('chart_xaxis', $texts['label'], ['#labels' => $balls]),
        'yaxis' => self::axis('chart_yaxis', $this->t('Elapsed time / average gap'), [
          '#min' => 0,
          '#plot_lines' => [self::plotLine(1, (string) $this->t('Average gap'))],
        ]),
      ],
      ['muted'],
    );
    // Elapsed time computed from today: valid until midnight.
    $chart['#cache'] = [
      'tags' => [SchemaInterface::LOTTO_STATS_CACHE_TAG],
      'contexts' => [DayClockInterface::CACHE_CONTEXT],
      'max-age' => $this->dayClock->secondsUntilTomorrow(),
    ];

    return $chart;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function performanceChart(Versions $version): array {
    $results = $this->chartData->predictionResults($version, self::PREDICTIONS_LIMIT);

    if ($results === []) {
      return [];
    }

    $matches = array_column($results, 'matches');
    // Expected matching numbers of a random grid (hypergeometric mean).
    $chance = round(($version->drawnBalls() ** 2) / Balls::BALL_MAX, self::PRECISION);
    $average = round(array_sum($matches) / count($matches), self::PRECISION);
    $dates = array_map(fn (array $result): string => $this->dateFormatter->format(
      $result['date'],
      'custom',
      'd/m/Y',
    ), $results);

    $chart = $this->chart(
      'jpf_charts_performance_' . $version->value,
      $this->t('Performance of the algorithm @version', ['@version' => $version->value]),
      [
        'series' => $this->performanceSeries($results),
        // Accessible table: the lucky ball, otherwise only in the colors.
        'series_lucky' => $this->luckySeries($results),
        'xaxis' => self::axis('chart_xaxis', $this->t('Draw'), ['#labels' => $dates]),
        'yaxis' => self::axis('chart_yaxis', $this->t('Matching numbers'), [
          '#min' => 0,
          '#max' => $version->drawnBalls(),
          '#plot_lines' => [
            self::plotLine($chance, (string) $this->t('Chance: @value', ['@value' => $chance])),
            self::plotLine($average, (string) $this->t('Algorithm: @value', ['@value' => $average])),
          ],
        ]),
      ],
      ['muted', 'accent'],
    );
    $chart['#raw_options']['options']['scales']['y']['ticks']['stepSize'] = 1;
    $chart['#cache'] = ['tags' => ['prediction_list', SchemaInterface::LOTTO_DRAWS_CACHE_TAG]];

    return $chart;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function trendChart(Versions $version): array {
    $results = $this->chartData->predictionResults($version, self::TREND_LIMIT);

    if (count($results) < self::TREND_WINDOW) {
      return [];
    }

    [$averages, $dates] = $this->rollingAverages($results);
    $chance = round(($version->drawnBalls() ** 2) / Balls::BALL_MAX, self::PRECISION);

    $chart = $this->chart(
      'jpf_charts_trend_' . $version->value,
      $this->t('Trend of the algorithm @version', ['@version' => $version->value]),
      [
        'series' => [
          '#type' => 'chart_data',
          '#title' => $this->t('Rolling average'),
          '#data' => $averages,
          '#raw_options' => ['jpfRole' => 'accent', 'pointRadius' => 0],
        ],
        'xaxis' => self::axis('chart_xaxis', $this->t('Draw'), ['#labels' => $dates]),
        'yaxis' => self::axis('chart_yaxis', $this->t('Matching numbers'), [
          '#min' => 0,
          '#plot_lines' => [self::plotLine($chance, (string) $this->t('Chance: @value', ['@value' => $chance]))],
        ]),
      ],
      ['muted'],
    );
    $chart['#chart_type'] = 'line';
    $chart['#cache'] = ['tags' => ['prediction_list', SchemaInterface::LOTTO_DRAWS_CACHE_TAG]];

    return $chart;
  }

  /**
   * Computes the rolling averages of matching numbers.
   *
   * @param list<array{draw_id: int, date: int, matches: int, lucky: bool}> $results
   *   The predictions results (at least TREND_WINDOW).
   *
   * @return array{list<float>, list<string>}
   *   The averages and the dates of their last draw.
   */
  private function rollingAverages(array $results): array {
    $matches = array_column($results, 'matches');
    $averages = [];
    $dates = [];

    foreach (range(self::TREND_WINDOW - 1, count($results) - 1) as $index) {
      $window = array_slice($matches, $index - self::TREND_WINDOW + 1, self::TREND_WINDOW);
      $averages[] = round(array_sum($window) / self::TREND_WINDOW, self::PRECISION);
      $dates[] = $this->dateFormatter->format($results[$index]['date'], 'custom', 'd/m/Y');
    }

    return [$averages, $dates];
  }

  /**
   * Gets the texts and role of a delay chart.
   *
   * No colon in the titles: the Charts figure wrapper (filtered markup) would
   * take the beginning of its aria-label for a protocol.
   *
   * @param string $table
   *   The stats table.
   *
   * @return array{title: \Stringable, label: \Stringable, role: string}
   *   The chart title, the balls label and the series role.
   */
  private function delayTexts(string $table): array {
    return match ($table) {
      SchemaInterface::LOTTO_STATS_LUCKY_TABLE => [
        'title' => $this->t('Delay of the lucky balls'),
        'label' => $this->t('Lucky balls'),
        'role' => 'lucky',
      ],
      default => [
        'title' => $this->t('Delay of the balls'),
        'label' => $this->t('Balls'),
        'role' => 'ball',
      ],
    };
  }

  /**
   * Builds the series of a delay chart.
   *
   * @param list<array{ball: int, elapsed: int, frequency: int}> $delays
   *   The delays.
   * @param string $role
   *   The series role (ball or lucky).
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private function delaySeries(array $delays, string $role): array {
    return [
      '#type' => 'chart_data',
      '#title' => $this->t('Elapsed time / average gap'),
      '#data' => array_map(
        static fn (array $delay): float => round($delay['elapsed'] / $delay['frequency'], self::PRECISION),
        $delays,
      ),
      '#raw_options' => [
        'jpfRole' => $role,
        'jpfTooltips' => array_map(fn (array $delay): string => (string) $this->formatPlural(
          $delay['elapsed'],
          '1 day since the last outing (average gap: @frequency days)',
          '@count days since the last outing (average gap: @frequency days)',
          ['@frequency' => $delay['frequency']],
        ), $delays),
      ],
    ];
  }

  /**
   * Builds the series of a performance chart.
   *
   * @param list<array{draw_id: int, date: int, matches: int, lucky: bool}> $results
   *   The predictions results.
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private function performanceSeries(array $results): array {
    return [
      '#type' => 'chart_data',
      '#title' => $this->t('Matching numbers'),
      '#data' => array_column($results, 'matches'),
      '#raw_options' => [
        'jpfRoles' => array_map(
          static fn (array $result): string => PredictionResult::fromResult(
            $result['matches'],
            $result['lucky'],
          )->value,
          $results,
        ),
        'jpfTooltips' => array_map($this->resultTooltip(...), $results),
        // Losses (0 matching number) stay visible.
        'minBarLength' => self::MIN_BAR_LENGTH,
      ],
    ];
  }

  /**
   * Builds the lucky ball series of a performance chart (accessible table).
   *
   * @param list<array{draw_id: int, date: int, matches: int, lucky: bool}> $results
   *   The predictions results.
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private function luckySeries(array $results): array {
    return self::tableSeries(
      $this->t('Lucky ball matched (1 = yes)'),
      array_map(static fn (array $result): int => (int) $result['lucky'], $results),
    );
  }

  /**
   * Builds the tooltip of a prediction result.
   *
   * @param array{draw_id: int, date: int, matches: int, lucky: bool} $result
   *   The result.
   *
   * @return string
   *   The tooltip.
   */
  private function resultTooltip(array $result): string {
    $matches = $this->formatPlural($result['matches'], '1 matching number', '@count matching numbers');

    return (
      $result['lucky']
        ? (string) $this->t('@matches + lucky ball', ['@matches' => $matches])
        : (string) $matches
    );
  }

}
