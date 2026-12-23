<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Services\ChartDataInterface;
use Drupal\jpf_charts\Services\DistributionChartBuilder;
use Drupal\jpf_charts\Services\DrawStatistics;
use Drupal\jpf_charts\Services\Probabilities;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;

#[CoversClass(DistributionChartBuilder::class)]
#[Group('Custom')]
#[TestDox('Charts: DistributionChartBuilder unit')]
final class DistributionChartBuilderTest extends UnitTestCase {

  /**
   * Draws of the tests.
   */
  private const array DRAWS = [
    [1, 2, 3, 4, 5],
    [2, 4, 6, 8, 10],
    [25, 30, 35, 40, 49],
  ];

  private ChartDataInterface&Stub $chartData;

  private DistributionChartBuilder $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->chartData = $this->createStub(ChartDataInterface::class);
    $this->builder = new DistributionChartBuilder($this->chartData, new DrawStatistics(), new Probabilities(), $this->getStringTranslationStub());
  }

  #[Test]
  #[TestDox('Charts are empty without data')]
  public function emptyWithoutData(): void {
    $this->chartData->method('ballCounts')->willReturn([]);
    $this->chartData->method('drawsNumbers')->willReturn([[1, 2, 3, 4, 5]]);

    $this->assertSame([], $this->builder->outingsChart(SchemaInterface::LOTTO_STATS_BALLS_TABLE));
    $this->assertSame([], $this->builder->repeatChart(Versions::Fifth), 'No previous draw.');
  }

  #[Test]
  #[TestDox('outingsChart() is empty without any outing (no average, no division by zero)')]
  public function outingsChartWithoutOuting(): void {
    $this->chartData->method('ballCounts')->willReturn([['ball' => 1, 'count' => 0], ['ball' => 2, 'count' => 0]]);

    $this->assertSame([], $this->builder->outingsChart(SchemaInterface::LOTTO_STATS_LUCKY_TABLE));
  }

  #[Test]
  #[TestDox('Draws based charts carry the draws cache tag')]
  public function drawsChartsCacheTag(): void {
    $this->chartData->method('drawsNumbers')->willReturn(self::DRAWS);

    foreach (['sumChart', 'parityChart', 'repeatChart', 'lastDigitChart'] as $method) {
      $this->assertSame([SchemaInterface::LOTTO_DRAWS_CACHE_TAG], $this->builder->$method(Versions::Fifth)['#cache']['tags'], $method);
    }
  }

  #[Test]
  #[TestDox('outingsChart() gives the gap to the average in percent, outings in the tooltips')]
  public function outingsChart(): void {
    $this->chartData->method('ballCounts')->willReturn([
      ['ball' => 1, 'count' => 90],
      ['ball' => 2, 'count' => 110],
    ]);

    $chart = $this->builder->outingsChart(SchemaInterface::LOTTO_STATS_LUCKY_TABLE);

    $this->assertSame('column', $chart['#chart_type']);
    $this->assertSame([-10.0, 10.0], $chart['series']['#data']);
    // The outings, otherwise only in the tooltips: accessible table only.
    $this->assertSame(array_column($this->chartData->ballCounts(SchemaInterface::LOTTO_STATS_BALLS_TABLE), 'count'), $chart['series_counts']['#data']);
    $this->assertTrue($chart['series_counts']['#raw_options']['hidden']);
    $this->assertSame('lucky', $chart['series']['#raw_options']['jpfRole']);
    $this->assertSame(['90 outings (average: 100)', '110 outings (average: 100)'], $chart['series']['#raw_options']['jpfTooltips']);
    $this->assertSame(['1', '2'], $chart['xaxis']['#labels']);
  }

  #[Test]
  #[TestDox('sumChart() counts the draws by sum class, series before the axes, chance line')]
  public function sumChart(): void {
    $this->chartData->method('drawsNumbers')->willReturn(self::DRAWS);

    $chart = $this->builder->sumChart(Versions::Fifth);

    // Sums 15, 30 and 179.
    $this->assertSame(['10-19', '20-29', '30-39'], array_slice($chart['xaxis']['#labels'], 0, 3));
    $this->assertSame('170-179', array_last($chart['xaxis']['#labels']));
    $this->assertSame([1, 0, 1], array_slice($chart['series_draws']['#data'], 0, 3));
    $this->assertSame(1, array_last($chart['series_draws']['#data']));
    $this->assertSame('line', $chart['series_chance']['#chart_type']);
    $this->assertSame('expected', $chart['series_chance']['#raw_options']['jpfRole']);
    $this->assertCount(count($chart['xaxis']['#labels']), $chart['series_chance']['#data']);
    $this->assertTrue($chart['#legend']);
    // Charts merges the raw options of each child into the categories: the
    // axes must come after the series.
    $this->assertSame(['series_draws', 'series_chance', 'xaxis', 'yaxis'], array_values(array_filter(array_keys($chart), static fn (string $key): bool => !str_starts_with($key, '#'))));
  }

  #[Test]
  #[TestDox('parityChart() counts the even and low numbers per draw')]
  public function parityChart(): void {
    $this->chartData->method('drawsNumbers')->willReturn(self::DRAWS);

    $chart = $this->builder->parityChart(Versions::Fifth);

    $this->assertSame(['0', '1', '2', '3', '4', '5'], $chart['xaxis']['#labels']);
    $this->assertSame([0, 0, 2, 0, 0, 1], $chart['series_even']['#data']);
    $this->assertSame([1, 0, 0, 0, 0, 2], $chart['series_low']['#data']);
    $this->assertEqualsWithDelta(3.0, array_sum($chart['series_chance']['#data']), 0.5);
  }

  #[Test]
  #[TestDox('repeatChart() counts the numbers of the previous draw drawn again')]
  public function repeatChart(): void {
    $this->chartData->method('drawsNumbers')->willReturn(self::DRAWS);

    $chart = $this->builder->repeatChart(Versions::Fifth);

    // Draw 2 shares 2 and 4 with draw 1, draw 3 shares nothing with draw 2.
    $this->assertSame([1, 0, 1, 0, 0, 0], $chart['series_draws']['#data']);
  }

  #[Test]
  #[TestDox('lastDigitChart() counts the outings by last digit, chance by numbers per digit')]
  public function lastDigitChart(): void {
    $this->chartData->method('drawsNumbers')->willReturn(self::DRAWS);

    $chart = $this->builder->lastDigitChart(Versions::Fifth);

    $this->assertSame([3, 1, 2, 1, 2, 3, 1, 0, 1, 1], $chart['series_outings']['#data']);
    // 15 outings: 4 numbers of 49 end with 0, 5 with 1.
    $this->assertSame(1.2, $chart['series_chance']['#data'][0]);
    $this->assertSame(1.5, $chart['series_chance']['#data'][1]);
  }

}
