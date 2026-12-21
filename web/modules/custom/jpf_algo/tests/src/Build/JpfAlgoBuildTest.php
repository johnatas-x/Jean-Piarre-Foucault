<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Build;

use Drupal\jpf_algo\Controller\AlgoController;
use Drupal\jpf_algo\Services\AlgoClient;
use Drupal\jpf_algo\Services\PredictionSaver;
use Drupal\jpf_utils\Plugin\Menu\PublicMenuLink;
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

    $this->assertSame('JPF: Algorithm', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['jpf_utils:jpf_utils', 'jpf_store:jpf_store', 'jpf_stats:jpf_stats'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition is correct')]
  public function servicesDefinition(): void {
    $services = $this->parseYaml('jpf_algo.services.yml');

    $this->assertCommonServices($services);
    $this->assertArrayHasKey(AlgoClient::class, $services['services']);
    $this->assertArrayHasKey(PredictionSaver::class, $services['services']);
  }

  #[Test]
  #[TestDox('Menu links definition is correct')]
  public function menuLinksDefinition(): void {
    $links = $this->parseYaml('jpf_algo.links.menu.yml');

    $this->assertSame(['jpf_algo.versions.main'], array_keys($links));
    $this->assertSame(AlgoController::VERSIONS_ROUTE, $links['jpf_algo.versions.main']['route_name'] ?? NULL);
    $this->assertSame('main', $links['jpf_algo.versions.main']['menu_name'] ?? NULL);
    $this->assertSame(PublicMenuLink::class, $links['jpf_algo.versions.main']['class'] ?? NULL);
  }

}
