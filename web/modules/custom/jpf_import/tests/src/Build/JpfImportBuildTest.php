<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_import\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_import module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Import: Build configuration')]
final class JpfImportBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_import.info.yml');

    $this->assertSame('JPF : Data import', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['jpf_store:jpf_store', 'ultimate_cron:ultimate_cron'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_import.services.yml');

    $this->assertCommonServices($services);
  }

}
