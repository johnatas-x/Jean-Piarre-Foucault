<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_algo module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Algo: Build configuration')]
final class JpfAlgoBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_algo.info.yml');

    $this->assertSame('JPF : Algorithm', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['jpf_store:jpf_store', 'jpf_stats:jpf_stats'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_algo.services.yml');

    $this->assertCommonServices($services);
  }

}
