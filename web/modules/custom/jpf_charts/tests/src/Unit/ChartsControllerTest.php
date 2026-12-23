<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Controller\ChartsController;
use Drupal\jpf_charts\Services\ChartBuilderInterface;
use Drupal\jpf_charts\Services\DistributionChartBuilderInterface;
use Drupal\jpf_charts\Services\EvolutionChartBuilderInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(ChartsController::class)]
#[Group('Custom')]
#[TestDox('Charts: ChartsController unit')]
final class ChartsControllerTest extends UnitTestCase {

  #[Test]
  #[TestDox('content() lists the charts, balls/lucky balls in tabs, empty charts skipped')]
  public function contentSkipsEmptyCharts(): void {
    $chart_builder = $this->createMock(ChartBuilderInterface::class);
    $chart_builder->expects($this->exactly(2))
      ->method('delayChart')
      ->willReturnMap([
        [SchemaInterface::LOTTO_STATS_BALLS_TABLE, ['#type' => 'chart', '#chart_id' => 'balls']],
        [SchemaInterface::LOTTO_STATS_LUCKY_TABLE, ['#type' => 'chart', '#chart_id' => 'lucky']],
      ]);
    $distribution_chart_builder = $this->createStub(DistributionChartBuilderInterface::class);
    $distribution_chart_builder->method('outingsChart')->willReturnMap([
      [SchemaInterface::LOTTO_STATS_BALLS_TABLE, []],
      [SchemaInterface::LOTTO_STATS_LUCKY_TABLE, ['#type' => 'chart', '#chart_id' => 'lucky_outings']],
    ]);
    $distribution_chart_builder->method('sumChart')->willReturn(['#type' => 'chart']);
    $distribution_chart_builder->method('parityChart')->willReturn([]);
    $distribution_chart_builder->method('repeatChart')->willReturn([]);
    $distribution_chart_builder->method('lastDigitChart')->willReturn([]);
    $evolution_chart_builder = $this->createStub(EvolutionChartBuilderInterface::class);
    $evolution_chart_builder->method('evolutionChart')->willReturn([]);
    $evolution_chart_builder->method('luckyEvolutionChart')->willReturn([]);
    $controller = new ChartsController($chart_builder, $distribution_chart_builder, $evolution_chart_builder);
    $controller->setStringTranslation($this->getStringTranslationStub());

    $build = $controller->content();

    $this->assertSame('jpf_charts', $build['#theme']);
    $this->assertSame(
      ['Delays', 'Outings', 'Sum of the numbers'],
      array_map(static fn (array $chart): string => (string) $chart['title'], $build['#charts']),
    );
    // Both charts: tabs.
    $tabs = $build['#charts'][0]['chart'];
    $this->assertSame('jpf_charts_switch', $tabs['#theme']);
    $this->assertSame('jpf-charts-delay', $tabs['#id']);
    $this->assertSame(['balls', 'lucky'], array_keys($tabs['#items']));
    $this->assertSame('lucky', $tabs['#items']['lucky']['content']['#chart_id']);
    // One chart: no tabs.
    $this->assertSame('lucky_outings', $build['#charts'][1]['chart']['#chart_id']);
    $this->assertSame(
      [SchemaInterface::LOTTO_STATS_CACHE_TAG, SchemaInterface::LOTTO_DRAWS_CACHE_TAG],
      $build['#cache']['tags'],
    );
  }

}
