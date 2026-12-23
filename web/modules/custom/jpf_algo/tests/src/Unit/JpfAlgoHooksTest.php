<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\jpf_algo\Controller\AlgoController;
use Drupal\jpf_algo\Hook\JpfAlgoHooks;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Plugin\Menu\PublicMenuLink;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(JpfAlgoHooks::class)]
#[Group('Custom')]
#[TestDox('Algo: JpfAlgoHooks unit')]
final class JpfAlgoHooksTest extends UnitTestCase {

  #[Test]
  #[TestDox('theme() declares the versions list and version page templates')]
  public function themeDeclaresTemplates(): void {
    $theme = new JpfAlgoHooks()->theme();

    $this->assertSame(['jpf_algo_versions', 'jpf_algo_version'], array_keys($theme));
    $this->assertSame('jpf-algo-versions', $theme['jpf_algo_versions']['template']);
    $this->assertSame(['versions' => []], $theme['jpf_algo_versions']['variables']);
    $this->assertSame('jpf-algo-version', $theme['jpf_algo_version']['template']);
    $this->assertSame(
      ['version', 'end_date', 'prediction', 'form', 'performance_chart', 'trend_chart'],
      array_keys($theme['jpf_algo_version']['variables']),
    );
  }

  #[Test]
  #[TestDox('menuLinksDiscoveredAlter() adds one child link per version under "Algorithms"')]
  public function menuLinksAddsVersionChildren(): void {
    $links = [
      JpfAlgoHooks::MENU_LINK => [
        'id' => JpfAlgoHooks::MENU_LINK,
        'title' => 'Algorithms',
        'route_name' => AlgoController::VERSIONS_ROUTE,
        'menu_name' => 'main',
        'class' => PublicMenuLink::class,
        'weight' => 20,
      ],
    ];

    new JpfAlgoHooks()->menuLinksDiscoveredAlter($links);

    $this->assertCount(count(Versions::cases()) + 1, $links);
    $child = $links[JpfAlgoHooks::MENU_LINK . '.v5'] ?? NULL;
    $this->assertIsArray($child);
    $this->assertSame(AlgoController::VERSION_ROUTE, $child['route_name']);
    $this->assertSame(['version' => 'v5'], $child['route_parameters']);
    $this->assertSame(JpfAlgoHooks::MENU_LINK, $child['parent']);
    $this->assertSame('v5', $child['title']);
    $this->assertSame(PublicMenuLink::class, $child['class']);
  }

  #[Test]
  #[TestDox('menuLinksDiscoveredAlter() does nothing without the "Algorithms" link')]
  public function menuLinksWithoutParent(): void {
    $links = ['other' => ['id' => 'other']];

    new JpfAlgoHooks()->menuLinksDiscoveredAlter($links);

    $this->assertSame(['other' => ['id' => 'other']], $links);
  }

}
