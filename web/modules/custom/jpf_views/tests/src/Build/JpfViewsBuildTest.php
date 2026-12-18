<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Build;

use Drupal\Tests\jpf_utils\Build\JpfBuildTestBase;
use Drupal\jpf_utils\Plugin\Menu\PublicMenuLink;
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

    $this->assertSame('JPF: Data views', $info['name'] ?? NULL);
    $this->assertCommonModuleInfo($info);
    $this->assertSame(['view_custom_table:view_custom_table', 'drupal:views', 'jpf_stats:jpf_stats'], $info['dependencies'] ?? NULL);
  }

  #[Test]
  #[TestDox('Services definition has skip_procedural_hook_scan parameter')]
  public function servicesDefinitionHasSkipParameter(): void {
    $services = $this->parseYaml('jpf_views.services.yml');

    $this->assertCommonServices($services);
  }


  #[Test]
  #[TestDox('Menu and task links definition is correct')]
  public function linksDefinition(): void {
    $menu = $this->parseYaml('jpf_views.links.menu.yml');
    $tasks = $this->parseYaml('jpf_views.links.task.yml');

    $this->assertSame('view.lotto_stats_balls.page', $menu['jpf_views.stats']['route_name'] ?? NULL);
    $this->assertSame('main', $menu['jpf_views.stats']['menu_name'] ?? NULL);
    $this->assertSame(PublicMenuLink::class, $menu['jpf_views.stats']['class'] ?? NULL);
    $this->assertSame(
      ['view_id' => 'lotto_stats_balls', 'display_id' => 'page'],
      $menu['jpf_views.stats']['route_parameters'] ?? NULL,
      'Views raw route parameters are required for the active trail.',
    );
    $this->assertSame('jpf_views.stats', $menu['jpf_views.stats_lucky']['parent'] ?? NULL);

    $this->assertSame(['jpf_views.stats_balls', 'jpf_views.stats_lucky'], array_keys($tasks));
    $this->assertSame('view.lotto_stats_lucky.page', $tasks['jpf_views.stats_lucky']['route_name'] ?? NULL);

    foreach ($tasks as $task) {
      $this->assertSame('view.lotto_stats_balls.page', $task['base_route'] ?? NULL);
    }
  }

}
