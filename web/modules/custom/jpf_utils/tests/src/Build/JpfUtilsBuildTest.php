<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Build;

use Drupal\jpf_utils\Routing\RouteSubscriber;
use Drupal\jpf_utils\Services\CorePluralForms;
use Drupal\jpf_utils\Services\DayClock;
use Drupal\jpf_utils\Services\TranslationFileWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_utils module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Utils: Build configuration')]
final class JpfUtilsBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_utils.info.yml');

    $this->assertSame('JPF: Utils', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertTrue($info['required'] ?? FALSE);
    $this->assertSame(['potx:potx'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_utils.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(RouteSubscriber::class, $services['services']);
    $this->assertArrayHasKey(CorePluralForms::class, $services['services']);
    $this->assertArrayHasKey(DayClock::class, $services['services']);
    $this->assertArrayHasKey(TranslationFileWriter::class, $services['services']);
  }

}
