<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\jpf_charts\Services\ChartDataInterface;
use Drupal\jpf_charts\Services\DrawStatistics;
use Drupal\jpf_charts\Services\EvolutionChartBuilder;
use Drupal\jpf_charts\Services\EvolutionChartBuilderInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;

#[CoversClass(EvolutionChartBuilder::class)]
#[Group('Custom')]
#[TestDox('Charts: EvolutionChartBuilder unit')]
final class EvolutionChartBuilderTest extends UnitTestCase {

  private ChartDataInterface&Stub $chartData;

  private EvolutionChartBuilder $builder;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->chartData = $this->createStub(ChartDataInterface::class);
    $date_formatter = $this->createStub(DateFormatterInterface::class);
    $date_formatter->method('format')
      ->willReturnCallback(static fn (int $timestamp): string => date('d/m/Y', $timestamp));

    $this->builder = new EvolutionChartBuilder($this->chartData, new DrawStatistics(), $date_formatter, $this->getStringTranslationStub());
  }

  #[Test]
  #[TestDox('evolutionChart() is empty with less draws than the window')]
  public function emptyWithoutEnoughDraws(): void {
    $this->chartData->method('datedDraws')->willReturn([['date' => 0, 'numbers' => [1, 2, 3, 4, 5], 'lucky' => 1]]);

    $this->assertSame([], $this->builder->evolutionChart(Versions::Fifth));
    $this->assertSame([], $this->builder->luckyEvolutionChart(Versions::Fifth));
  }

  #[Test]
  #[TestDox('evolutionChart() gives one line per ball, the most drawn one visible, and its select')]
  public function evolutionChart(): void {
    $draws = array_map(static fn (int $index): array => [
      'date' => mktime(0, 0, 0, 1, 1, 2026) + $index * 86_400,
      // Ball 7 in every draw.
      'numbers' => [7, 10 + $index % 5, 20, 30, 40],
      // Lucky ball 4 every other draw.
      'lucky' => 3 + $index % 2,
    ], range(0, EvolutionChartBuilderInterface::WINDOW + EvolutionChartBuilderInterface::STEP - 1));
    $this->chartData->method('datedDraws')->willReturn($draws);

    $build = $this->builder->evolutionChart(Versions::Fifth);
    $chart = $build['chart'];

    $this->assertSame('line', $chart['#chart_type']);
    $this->assertSame('jpf-charts-evolution-v5', $chart['#id']);
    $this->assertSame('disabled', $chart['#accessible_table']);
    // Windows ending at draws 99 and 109.
    $this->assertCount(2, $chart['xaxis']['#labels']);
    $this->assertSame([100, 100], $chart['series_7']['#data']);
    $this->assertFalse($chart['series_7']['#raw_options']['hidden']);
    $this->assertTrue($chart['series_1']['#raw_options']['hidden']);
    $this->assertSame(['series_1', 'series_2'], array_slice(array_values(array_filter(array_keys($chart), static fn (string $key): bool => !str_starts_with($key, '#'))), 0, 2), 'Series before the axes.');
    $this->assertSame(10.2, $chart['yaxis']['#plot_lines'][0]['value']);
    $this->assertSame('jpf_charts_select', $build['select']['#theme']);
    $this->assertSame('jpf-charts-evolution-v5', $build['select']['#chart']);
    $this->assertSame(7, $build['select']['#selected']);
    $this->assertSame(range(1, 49), $build['select']['#options']);
  }

  #[Test]
  #[TestDox('luckyEvolutionChart() gives one line per lucky ball, chance at 1 in 10')]
  public function luckyEvolutionChart(): void {
    $draws = array_map(static fn (int $index): array => [
      'date' => mktime(0, 0, 0, 1, 1, 2026) + $index * 86_400,
      'numbers' => [1, 2, 3, 4, 5],
      'lucky' => [9, 2, 2, 2][$index % 4],
    ], range(0, EvolutionChartBuilderInterface::WINDOW - 1));
    $this->chartData->method('datedDraws')->willReturn($draws);

    $build = $this->builder->luckyEvolutionChart(Versions::Fifth);
    $chart = $build['chart'];

    $this->assertSame('jpf-charts-lucky-evolution-v5', $chart['#id']);
    $this->assertSame([75], $chart['series_2']['#data']);
    $this->assertSame([25], $chart['series_9']['#data']);
    $this->assertSame('lucky', $chart['series_2']['#raw_options']['jpfRole']);
    $this->assertSame(10.0, $chart['yaxis']['#plot_lines'][0]['value']);
    $this->assertSame(range(1, 10), $build['select']['#options']);
    $this->assertSame(2, $build['select']['#selected']);
  }

}
