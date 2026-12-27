<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\jpf_charts\Services\ChartBuilder;
use Drupal\jpf_charts\Services\ChartBuilderInterface;
use Drupal\jpf_charts\Services\ChartDataInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Services\DayClockInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(ChartBuilder::class)]
#[Group('Custom')]
#[TestDox('Charts: ChartBuilder unit')]
final class ChartBuilderTest extends UnitTestCase {

  private ChartDataInterface&MockObject $chartData;

  private ChartBuilder $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->chartData = $this->createMock(ChartDataInterface::class);
    $date_formatter = $this->createStub(DateFormatterInterface::class);
    $date_formatter->method('format')
      ->willReturnCallback(static fn (int $timestamp): string => date('d/m/Y', $timestamp));

    $day_clock = $this->createStub(DayClockInterface::class);
    $day_clock->method('secondsUntilTomorrow')->willReturn(3_600);

    $this->builder = new ChartBuilder($this->chartData, $date_formatter, $this->getStringTranslationStub(), $day_clock);
  }

  #[Test]
  #[TestDox('delayChart() returns an empty array without data')]
  public function delayChartWithoutData(): void {
    $this->chartData->expects($this->once())->method('ballDelays')->willReturn([]);

    $this->assertSame([], $this->builder->delayChart(SchemaInterface::LOTTO_STATS_BALLS_TABLE));
  }

  #[Test]
  #[TestDox('delayChart() builds a Chart.js column chart of elapsed time / average gap, line at 1')]
  public function delayChartOfBalls(): void {
    $this->chartData->expects($this->once())
      ->method('ballDelays')
      ->with(SchemaInterface::LOTTO_STATS_BALLS_TABLE)
      ->willReturn([
        ['ball' => 3, 'elapsed' => 1, 'frequency' => 4],
        ['ball' => 7, 'elapsed' => 30, 'frequency' => 9],
      ]);

    $chart = $this->builder->delayChart(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->assertSame('chart', $chart['#type']);
    $this->assertSame('column', $chart['#chart_type']);
    $this->assertSame(ChartBuilderInterface::LIBRARY, $chart['#chart_library']);
    $this->assertSame('Delay of the balls', (string) $chart['#title']);
    $this->assertSame('invisible', $chart['#accessible_table']);
    $this->assertSame(['jpf_charts/charts'], $chart['#attached']['library']);
    $this->assertSame([0.25, 3.33], $chart['series']['#data']);
    // Accessible table only (hidden datasets): days and average gaps.
    $this->assertSame([1, 30], $chart['series_elapsed']['#data']);
    $this->assertSame([4, 9], $chart['series_frequency']['#data']);
    $this->assertTrue($chart['series_elapsed']['#raw_options']['hidden']);
    $this->assertTrue($chart['series_frequency']['#raw_options']['hidden']);
    $this->assertSame('ball', $chart['series']['#raw_options']['jpfRole']);
    $this->assertSame([
      '1 day since the last outing (average gap: 4 days)',
      '30 days since the last outing (average gap: 9 days)',
    ], $chart['series']['#raw_options']['jpfTooltips']);
    $this->assertSame(['3', '7'], $chart['xaxis']['#labels']);
    $this->assertSame('', $chart['xaxis']['#labels_color'], 'Colors left to the theme.');
    $this->assertSame(0, $chart['yaxis']['#min']);
    $this->assertSame(1, $chart['yaxis']['#plot_lines'][0]['value']);
    $this->assertSame('muted', $chart['#raw_options']['options']['plugins']['annotation']['annotations']['plot_line_0']['jpfRole']);
    $this->assertSame([SchemaInterface::LOTTO_STATS_CACHE_TAG], $chart['#cache']['tags']);
    // Elapsed days: by timezone, until midnight.
    $this->assertSame([DayClockInterface::CACHE_CONTEXT], $chart['#cache']['contexts']);
    $this->assertSame(3_600, $chart['#cache']['max-age']);
  }

  #[Test]
  #[TestDox('delayChart() of the lucky balls uses the lucky role')]
  public function delayChartOfLuckyBalls(): void {
    $this->chartData->expects($this->once())->method('ballDelays')->willReturn([['ball' => 2, 'elapsed' => 10, 'frequency' => 10]]);

    $chart = $this->builder->delayChart(SchemaInterface::LOTTO_STATS_LUCKY_TABLE);

    $this->assertSame('Delay of the lucky balls', (string) $chart['#title']);
    $this->assertSame('Lucky balls', (string) $chart['xaxis']['#title']);
    $this->assertSame('lucky', $chart['series']['#raw_options']['jpfRole']);
    $this->assertSame([1.0], $chart['series']['#data']);
  }

  #[Test]
  #[TestDox('performanceChart() returns an empty array without prediction having a draw')]
  public function performanceChartWithoutData(): void {
    $this->chartData->expects($this->once())->method('predictionResults')->willReturn([]);

    $this->assertSame([], $this->builder->performanceChart(Versions::Fifth));
  }

  #[Test]
  #[TestDox('performanceChart() builds matching numbers per draw, colored by result, vs average and chance')]
  public function performanceChart(): void {
    $date = mktime(0, 0, 0, 12, 21, 2026);
    $this->chartData->expects($this->once())
      ->method('predictionResults')
      ->with(Versions::Fifth, ChartBuilderInterface::PREDICTIONS_LIMIT)
      ->willReturn([
        ['draw_id' => 1, 'date' => $date, 'matches' => 0, 'lucky' => FALSE],
        ['draw_id' => 2, 'date' => $date, 'matches' => 1, 'lucky' => TRUE],
        ['draw_id' => 3, 'date' => $date, 'matches' => 5, 'lucky' => FALSE],
      ]);

    $chart = $this->builder->performanceChart(Versions::Fifth);

    $this->assertSame('Performance of the algorithm v5', (string) $chart['#title']);
    $this->assertSame([0, 1, 5], $chart['series']['#data']);
    $this->assertSame(['loss', 'refund', 'big-win'], $chart['series']['#raw_options']['jpfRoles']);
    // The lucky ball, otherwise only in the colors: accessible table only.
    $this->assertSame([0, 1, 0], $chart['series_lucky']['#data']);
    $this->assertTrue($chart['series_lucky']['#raw_options']['hidden']);
    $this->assertSame(
      ['0 matching numbers', '1 matching number + lucky ball', '5 matching numbers'],
      $chart['series']['#raw_options']['jpfTooltips'],
    );
    $this->assertSame(['21/12/2026', '21/12/2026', '21/12/2026'], $chart['xaxis']['#labels']);
    $this->assertSame(5, $chart['yaxis']['#max']);
    // 5 numbers among 49: 5 × 5 / 49.
    $this->assertSame(0.51, $chart['yaxis']['#plot_lines'][0]['value']);
    $this->assertSame('Chance: 0.51', $chart['yaxis']['#plot_lines'][0]['label']);
    $this->assertSame(2.0, $chart['yaxis']['#plot_lines'][1]['value']);
    $this->assertSame('Algorithm: 2', $chart['yaxis']['#plot_lines'][1]['label']);
    $annotations = $chart['#raw_options']['options']['plugins']['annotation']['annotations'];
    $this->assertSame('muted', $annotations['plot_line_0']['jpfRole']);
    $this->assertSame('accent', $annotations['plot_line_1']['jpfRole']);
    $this->assertNotSame($annotations['plot_line_0']['label']['position'], $annotations['plot_line_1']['label']['position']);
    $this->assertSame(1, $chart['#raw_options']['options']['scales']['y']['ticks']['stepSize']);
    $this->assertGreaterThan(0, $chart['series']['#raw_options']['minBarLength'], 'Losses stay visible.');
    $this->assertSame(['prediction_list', SchemaInterface::LOTTO_DRAWS_CACHE_TAG], $chart['#cache']['tags']);
  }

  #[Test]
  #[TestDox('trendChart() returns an empty array with less predictions than the window')]
  public function trendChartWithoutEnoughData(): void {
    $this->chartData->expects($this->once())->method('predictionResults')->willReturn(array_fill(0, ChartBuilderInterface::TREND_WINDOW - 1, [
      'draw_id' => 1,
      'date' => 0,
      'matches' => 1,
      'lucky' => FALSE,
    ]));

    $this->assertSame([], $this->builder->trendChart(Versions::Fifth));
  }

  #[Test]
  #[TestDox('trendChart() builds the rolling average of matching numbers vs chance')]
  public function trendChart(): void {
    // 5 matching numbers for the last two predictions only: each window has
    // its own average (a shifted window would be detected).
    $results = array_map(static fn (int $index): array => [
      'draw_id' => $index,
      'date' => mktime(0, 0, 0, 1, $index, 2026),
      'matches' => $index >= ChartBuilderInterface::TREND_WINDOW
        ? 5
        : 0,
      'lucky' => FALSE,
    ], range(1, ChartBuilderInterface::TREND_WINDOW + 1));
    $this->chartData->expects($this->once())
      ->method('predictionResults')
      ->with(Versions::Fifth, ChartBuilderInterface::TREND_LIMIT)
      ->willReturn($results);

    $chart = $this->builder->trendChart(Versions::Fifth);

    $this->assertSame('line', $chart['#chart_type']);
    // Windows 1-10 (5 matching numbers once) and 2-11 (twice).
    $this->assertSame([0.5, 1.0], $chart['series']['#data']);
    $this->assertSame(['10/01/2026', '11/01/2026'], $chart['xaxis']['#labels']);
    $this->assertSame('accent', $chart['series']['#raw_options']['jpfRole']);
    $this->assertSame(0.51, $chart['yaxis']['#plot_lines'][0]['value']);
  }

}
