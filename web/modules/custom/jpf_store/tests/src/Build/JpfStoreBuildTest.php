<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Build;

use Drupal\jpf_store\Services\CsvHelper;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DrawCalendar;
use Drupal\jpf_store\Services\Schema;
use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_store module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Store: Build configuration')]
final class JpfStoreBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_store.info.yml');

    $this->assertSame('JPF: Data store', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['drush_batch_bar:drush_batch_bar', 'jpf_utils:jpf_utils'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_store.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(CsvHelper::class, $services['services']);
    $this->assertArrayHasKey(Database::class, $services['services']);
    $this->assertArrayHasKey(DrawCalendar::class, $services['services']);
    $this->assertArrayHasKey(Schema::class, $services['services']);
  }

}
