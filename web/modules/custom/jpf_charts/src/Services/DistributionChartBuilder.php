<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Distribution chart builder: outings and draws compared to chance.
 *
 * Charts render arrays, see ChartRenderTrait.
 */
class DistributionChartBuilder implements DistributionChartBuilderInterface {

  use ChartRenderTrait;
  use StringTranslationTrait;

  /**
   * Highest low number (as many low numbers as even ones: 24 of 49).
   */
  private const int LOW_MAX = 24;

  /**
   * Decimals of the displayed values.
   */
  private const int PRECISION = 1;

  /**
   * The DistributionChartBuilder constructor.
   *
   * @param \Drupal\jpf_charts\Services\ChartDataInterface $chartData
   *   The chart data service.
   * @param \Drupal\jpf_charts\Services\DrawStatisticsInterface $drawStatistics
   *   The draws statistics service.
   * @param \Drupal\jpf_charts\Services\ProbabilitiesInterface $probabilities
   *   The probabilities service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   */
  public function __construct(
    #[Autowire(service: ChartData::class)]
    private readonly ChartDataInterface $chartData,
    #[Autowire(service: DrawStatistics::class)]
    private readonly DrawStatisticsInterface $drawStatistics,
    #[Autowire(service: Probabilities::class)]
    private readonly ProbabilitiesInterface $probabilities,
    TranslationInterface $string_translation,
  ) {
    $this->setStringTranslation($string_translation);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function outingsChart(string $table): array {
    $counts = $this->chartData->ballCounts($table);

    // No outing (e.g. no lucky ball in the draws): no average to compare to.
    if (array_sum(array_column($counts, 'count')) === 0) {
      return [];
    }

    $texts = $this->outingsTexts($table);
    $balls = array_map(static fn (int $ball): string => (string) $ball, array_column($counts, 'ball'));

    $chart = $this->chart(
      'jpf_charts_outings_' . $table,
      $texts['title'],
      [
        'series' => $this->outingsSeries(array_column($counts, 'count'), $texts['role']),
        // Accessible table: the outings, otherwise only in the tooltips.
        'series_counts' => self::tableSeries($this->t('Outings'), array_column($counts, 'count')),
        'xaxis' => self::axis('chart_xaxis', $texts['label'], ['#labels' => $balls]),
        'yaxis' => self::axis('chart_yaxis', $this->t('Gap to the average (%)'), []),
      ],
      [],
    );
    $chart['#cache'] = ['tags' => [SchemaInterface::LOTTO_STATS_CACHE_TAG]];

    return $chart;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function sumChart(Versions $version): array {
    $draws = $this->chartData->drawsNumbers($version);
    $observed = $this->drawStatistics->sumClasses($draws, self::SUM_CLASS_WIDTH);

    if ($observed === []) {
      return [];
    }

    $expected = [];

    foreach ($this->probabilities->sumProbabilities($version->drawnBalls(), Balls::BALL_MAX) as $sum => $probability) {
      $class = intdiv($sum, self::SUM_CLASS_WIDTH) * self::SUM_CLASS_WIDTH;
      $expected[$class] = ($expected[$class] ?? 0) + ($probability * count($draws));
    }

    $classes = array_keys($observed);
    $labels = array_map(
      static fn (int $class): string => $class . '-' . ($class + self::SUM_CLASS_WIDTH - 1),
      $classes,
    );

    return $this->distributionChart(
      'jpf_charts_sum_' . $version->value,
      $this->t('Sum of the numbers'),
      $this->t('Sum of the numbers'),
      $labels,
      [
        'draws' => self::observedSeries($this->t('Draws'), 'ball', array_values($observed)),
        'chance' => $this->expectedSeries(array_map(
          static fn (int $class): float => $expected[$class] ?? 0.0,
          $classes,
        )),
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function parityChart(Versions $version): array {
    $draws = $this->chartData->drawsNumbers($version);

    if ($draws === []) {
      return [];
    }

    $picked = $version->drawnBalls();
    $even = $this->drawStatistics->matchingCounts(
      $draws,
      $picked,
      static fn (int $number): bool => ($number % 2) === 0,
    );
    $low = $this->drawStatistics->matchingCounts(
      $draws,
      $picked,
      static fn (int $number): bool => $number <= self::LOW_MAX,
    );
    // As many even numbers as low ones: same chance.
    $chance = $this->probabilities->hypergeometric($picked, self::LOW_MAX, Balls::BALL_MAX);

    return $this->distributionChart(
      'jpf_charts_parity_' . $version->value,
      $this->t('Even and low numbers'),
      $this->t('Numbers per draw'),
      self::countLabels($picked),
      [
        'even' => self::observedSeries($this->t('Even numbers'), 'ball', $even),
        'low' => self::observedSeries($this->t('Low numbers (1-24)'), 'accent', $low),
        'chance' => $this->expectedSeries(array_map(
          static fn (float $probability): float => $probability * count($draws),
          $chance,
        )),
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function repeatChart(Versions $version): array {
    $picked = $version->drawnBalls();
    $observed = $this->drawStatistics->repeatCounts($this->chartData->drawsNumbers($version), $picked);
    $total = array_sum($observed);

    if ($total === 0) {
      return [];
    }

    $chance = $this->probabilities->hypergeometric($picked, $picked, Balls::BALL_MAX);

    return $this->distributionChart(
      'jpf_charts_repeat_' . $version->value,
      $this->t('Numbers of the previous draw'),
      $this->t('Numbers per draw'),
      self::countLabels($picked),
      [
        'draws' => self::observedSeries($this->t('Draws'), 'ball', $observed),
        'chance' => $this->expectedSeries(array_map(
          static fn (float $probability): float => $probability * $total,
          $chance,
        )),
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lastDigitChart(Versions $version): array {
    $numbers = array_merge(...$this->chartData->drawsNumbers($version));

    if ($numbers === []) {
      return [];
    }

    // Each number has the same chance: by count of numbers per last digit.
    $numbers_per_digit = $this->drawStatistics->lastDigitCounts(Balls::classicNumbers());
    $expected = array_map(
      static fn (int $count): float => (count($numbers) * $count) / Balls::BALL_MAX,
      $numbers_per_digit,
    );

    return $this->distributionChart(
      'jpf_charts_last_digit_' . $version->value,
      $this->t('Last digits'),
      $this->t('Last digit'),
      self::countLabels(DrawStatistics::DIGITS - 1),
      [
        'outings' => self::observedSeries(
          $this->t('Outings'),
          'ball',
          $this->drawStatistics->lastDigitCounts($numbers),
        ),
        'chance' => $this->expectedSeries($expected),
      ],
      $this->t('Outings'),
    );
  }

  /**
   * Gets the texts and role of an outings chart.
   *
   * No colon in the titles (see ChartBuilder::delayTexts()).
   *
   * @param string $table
   *   The stats table.
   *
   * @return array{title: \Stringable, label: \Stringable, role: string}
   *   The chart title, the balls label and the series role.
   */
  private function outingsTexts(string $table): array {
    return match ($table) {
      SchemaInterface::LOTTO_STATS_LUCKY_TABLE => [
        'title' => $this->t('Outings of the lucky balls'),
        'label' => $this->t('Lucky balls'),
        'role' => 'lucky',
      ],
      default => [
        'title' => $this->t('Outings of the balls'),
        'label' => $this->t('Balls'),
        'role' => 'ball',
      ],
    };
  }

  /**
   * Builds the series of an outings chart (gap to the average in percent).
   *
   * @param list<int> $counts
   *   The outings count of each ball.
   * @param string $role
   *   The series role (ball or lucky).
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private function outingsSeries(array $counts, string $role): array {
    $average = array_sum($counts) / max(count($counts), 1);

    return [
      '#type' => 'chart_data',
      '#title' => $this->t('Gap to the average (%)'),
      '#data' => array_map(
        static fn (int $count): float => round((($count / $average) - 1) * 100, self::PRECISION),
        $counts,
      ),
      '#raw_options' => [
        'jpfRole' => $role,
        'jpfTooltips' => array_map(fn (int $count): string => (string) $this->formatPlural(
          $count,
          '1 outing (average: @average)',
          '@count outings (average: @average)',
          ['@average' => round($average, self::PRECISION)],
        ), $counts),
      ],
    ];
  }

  /**
   * Builds a distribution chart (observed bars, expected line, legend).
   *
   * @param string $id
   *   The chart ID.
   * @param \Stringable $title
   *   The chart title.
   * @param \Stringable $x_title
   *   The x axis title.
   * @param list<string> $labels
   *   The categories.
   * @param array<string, array<string, mixed>> $series
   *   The series render arrays, keyed by name.
   * @param \Stringable|null $y_title
   *   The y axis title, "Draws" by default.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  private function distributionChart(
    string $id,
    \Stringable $title,
    \Stringable $x_title,
    array $labels,
    array $series,
    ?\Stringable $y_title = NULL,
  ): array {
    $children = [];

    // Series first: Charts merges the raw options of each child into the
    // categories, the x axis (after them) resets them.
    foreach ($series as $key => $item) {
      $children['series_' . $key] = $item;
    }

    $children['xaxis'] = self::axis('chart_xaxis', $x_title, ['#labels' => $labels]);
    $children['yaxis'] = self::axis('chart_yaxis', $y_title ?? $this->t('Draws'), ['#min' => 0]);

    $chart = $this->chart($id, $title, $children, []);
    $chart['#legend'] = TRUE;
    $chart['#legend_position'] = 'top';
    // Computed from the draws.
    $chart['#cache'] = ['tags' => [SchemaInterface::LOTTO_DRAWS_CACHE_TAG]];

    return $chart;
  }

  /**
   * Builds the expected series of chance (line).
   *
   * @param list<float> $data
   *   The expected count per category.
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private function expectedSeries(array $data): array {
    return [
      '#type' => 'chart_data',
      '#chart_type' => 'line',
      '#title' => $this->t('Chance'),
      '#data' => array_map(static fn (float $value): float => round($value, self::PRECISION), $data),
      '#raw_options' => ['jpfRole' => 'expected'],
    ];
  }

  /**
   * Builds an observed series (bars).
   *
   * @param \Stringable $title
   *   The series title.
   * @param string $role
   *   The series role.
   * @param list<int> $data
   *   The count per category.
   *
   * @return array<string, mixed>
   *   The series render array.
   */
  private static function observedSeries(\Stringable $title, string $role, array $data): array {
    return [
      '#type' => 'chart_data',
      '#title' => $title,
      '#data' => $data,
      '#raw_options' => ['jpfRole' => $role],
    ];
  }

  /**
   * Gets the labels of the counts from 0 to a maximum.
   *
   * @param int $max
   *   The maximum.
   *
   * @return list<string>
   *   The labels.
   */
  private static function countLabels(int $max): array {
    return array_map(static fn (int $count): string => (string) $count, range(0, $max));
  }

}
