<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Build;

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

    $this->assertSame('JPF : Data charts', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['charts:charts', 'charts:charts_chartjs', 'jpf_stats:jpf_stats'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_charts.services.yml');

    $this->assertCommonServices($services);
  }

}
