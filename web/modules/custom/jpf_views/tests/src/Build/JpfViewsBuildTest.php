<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_views module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Views: Build configuration')]
final class JpfViewsBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_views.info.yml');

    $this->assertSame('JPF : Data views', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['view_custom_table:view_custom_table', 'drupal:views', 'jpf_stats:jpf_stats'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition has skip_procedural_hook_scan parameter')]
  public function servicesDefinitionHasSkipParameter(): void {
    $services = $this->parseYaml('jpf_views.services.yml');

    $this->assertCommonServices($services);
  }

}
