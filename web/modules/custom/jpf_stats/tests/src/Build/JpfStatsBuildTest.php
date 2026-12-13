<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Build;

use Drupal\jpf_stats\Services\FillStats;
use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_stats module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Stats: Build configuration')]
final class JpfStatsBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_stats.info.yml');

    $this->assertSame('JPF : Data stats', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(
      [
        'drush_batch_bar:drush_batch_bar',
        'jpf_import:jpf_import',
        'jpf_store:jpf_store',
        'jpf_utils:jpf_utils',
      ],
      $info['dependencies'] ?? NULL,
    );
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_stats.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(FillStats::class, $services['services']);
  }

}
