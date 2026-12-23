<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Hook\JpfChartsHooks;
use Drupal\jpf_charts\Services\ChartBuilderInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(JpfChartsHooks::class)]
#[Group('Custom')]
#[TestDox('Charts: JpfChartsHooks unit')]
final class JpfChartsHooksTest extends UnitTestCase {

  #[Test]
  #[TestDox('theme() declares the charts page, dataset select and charts tabs templates')]
  public function themeDeclaresTemplate(): void {
    $theme = new JpfChartsHooks($this->createStub(ChartBuilderInterface::class))->theme();

    $this->assertSame(['jpf_charts', 'jpf_charts_select', 'jpf_charts_switch'], array_keys($theme));
    $this->assertSame('jpf-charts-switch', $theme['jpf_charts_switch']['template']);
    $this->assertSame('jpf-charts-select', $theme['jpf_charts_select']['template']);
    $this->assertSame('jpf-charts', $theme['jpf_charts']['template']);
    $this->assertSame(['charts' => []], $theme['jpf_charts']['variables']);
  }

  #[Test]
  #[TestDox('preprocessJpfAlgoVersion() adds the performance and trend charts of the version')]
  public function preprocessAddsPerformanceChart(): void {
    $chart_builder = $this->createMock(ChartBuilderInterface::class);
    $chart_builder->expects($this->once())
      ->method('performanceChart')
      ->with(Versions::Fifth)
      ->willReturn(['#type' => 'chart']);
    $chart_builder->expects($this->once())
      ->method('trendChart')
      ->with(Versions::Fifth)
      ->willReturn([]);
    $variables = ['version' => 'v5'];

    new JpfChartsHooks($chart_builder)->preprocessJpfAlgoVersion($variables);

    $this->assertSame(['#type' => 'chart'], $variables['performance_chart']);
    $this->assertSame([], $variables['trend_chart']);
    // Charts appearing with the next imported draw.
    $this->assertSame([SchemaInterface::LOTTO_DRAWS_CACHE_TAG], $variables['#cache']['tags']);
  }

  #[Test]
  #[TestDox('preprocessJpfAlgoVersion() does nothing for an unknown version')]
  public function preprocessIgnoresUnknownVersion(): void {
    $chart_builder = $this->createMock(ChartBuilderInterface::class);
    $chart_builder->expects($this->never())->method('performanceChart');
    $chart_builder->expects($this->never())->method('trendChart');
    $variables = ['version' => 'v99'];

    new JpfChartsHooks($chart_builder)->preprocessJpfAlgoVersion($variables);

    $this->assertSame(['version' => 'v99'], $variables);
  }

}
