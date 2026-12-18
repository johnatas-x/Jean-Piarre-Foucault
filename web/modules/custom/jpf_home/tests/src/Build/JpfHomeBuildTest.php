<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_home\Build;

use Drupal\jpf_home\Services\HomepageHelper;
use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Build tests for jpf_home module YAML configuration.
 */
#[Group('Custom')]
#[TestDox('Home: Build configuration')]
final class JpfHomeBuildTest extends JpfBuildTestBase {

  #[Test]
  #[TestDox('Info definition is correct')]
  public function infoDefinition(): void {
    $info = $this->parseYaml('jpf_home.info.yml');

    $this->assertSame('JPF: Home', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['jpf_store:jpf_store'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_home.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(HomepageHelper::class, $services['services']);
  }

  #[Test]
  #[TestDox('Libraries definition is correct')]
  public function librariesDefinition(): void {
    $libraries = $this->parseYaml('jpf_home.libraries.yml');

    $this->assertArrayHasKey('jpf_home', $libraries);
    $this->assertSame('1.x', $libraries['jpf_home']['version'] ?? NULL);
    $this->assertArrayHasKey('theme', $libraries['jpf_home']['css'] ?? []);
    $this->assertArrayHasKey('assets/css/jpf_home.css', $libraries['jpf_home']['css']['theme'] ?? []);
    $this->assertFileExists($this->getExtensionFile('assets/css/jpf_home.css'));
  }


  #[Test]
  #[TestDox('Menu links definition is correct')]
  public function menuLinksDefinition(): void {
    $links = $this->parseYaml('jpf_home.links.menu.yml');

    $this->assertSame('<front>', $links['jpf_home.front']['route_name'] ?? NULL);
    $this->assertSame('main', $links['jpf_home.front']['menu_name'] ?? NULL);
  }

}
