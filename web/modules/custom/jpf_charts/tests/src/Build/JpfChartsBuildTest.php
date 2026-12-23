<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Build;

use Drupal\jpf_charts\Controller\ChartsController;
use Drupal\jpf_charts\Services\ChartBuilder;
use Drupal\jpf_charts\Services\ChartData;
use Drupal\jpf_charts\Services\DistributionChartBuilder;
use Drupal\jpf_charts\Services\DrawStatistics;
use Drupal\jpf_charts\Services\EvolutionChartBuilder;
use Drupal\jpf_charts\Services\Probabilities;
use Drupal\jpf_utils\Plugin\Menu\PublicMenuLink;
use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_charts module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Charts: Build configuration')]
final class JpfChartsBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_charts.info.yml');

    $this->assertSame('JPF: Data charts', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['charts:charts', 'charts:charts_chartjs', 'jpf_views:jpf_views'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_charts.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(ChartBuilder::class, $services['services']);
    $this->assertArrayHasKey(ChartData::class, $services['services']);
    $this->assertArrayHasKey(DistributionChartBuilder::class, $services['services']);
    $this->assertArrayHasKey(DrawStatistics::class, $services['services']);
    $this->assertArrayHasKey(EvolutionChartBuilder::class, $services['services']);
    $this->assertArrayHasKey(Probabilities::class, $services['services']);
  }

  #[Test]
  #[TestDox('Libraries definition is correct and files exist')]
  public function librariesDefinition(): void {
    $libraries = $this->parseYaml('jpf_charts.libraries.yml');

    $this->assertSame(['charts'], array_keys($libraries));
    $this->assertArrayNotHasKey('version', $libraries['charts'], 'JS cache busted on each cache rebuild.');
    $this->assertSame(['core/drupal', 'core/once', 'charts_chartjs/charts_chartjs'], $libraries['charts']['dependencies'] ?? NULL);

    foreach (array_keys($libraries['charts']['js'] ?? []) as $file) {
      $this->assertFileExists($this->getExtensionFile((string) $file));
    }
  }

  #[Test]
  #[TestDox('Charts page is a tab of the statistics and keeps "Statistics" active in the main menu')]
  public function linksDefinition(): void {
    $tasks = $this->parseYaml('jpf_charts.links.task.yml');
    $links = $this->parseYaml('jpf_charts.links.menu.yml');

    $this->assertSame(ChartsController::ROUTE, $tasks['jpf_charts.stats']['route_name'] ?? NULL);
    $this->assertSame('view.lotto_stats_balls.page', $tasks['jpf_charts.stats']['base_route'] ?? NULL);
    $this->assertSame(ChartsController::ROUTE, $links['jpf_charts.stats']['route_name'] ?? NULL);
    $this->assertSame('jpf_views.stats', $links['jpf_charts.stats']['parent'] ?? NULL);
    $this->assertSame('main', $links['jpf_charts.stats']['menu_name'] ?? NULL);
    $this->assertSame(PublicMenuLink::class, $links['jpf_charts.stats']['class'] ?? NULL);
  }

}
