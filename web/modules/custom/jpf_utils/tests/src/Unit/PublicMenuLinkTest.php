<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Menu\StaticMenuLinkOverridesInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\jpf_utils\Plugin\Menu\PublicMenuLink;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(PublicMenuLink::class)]
#[Group('Custom')]
#[TestDox('Utils: PublicMenuLink unit')]
final class PublicMenuLinkTest extends UnitTestCase {

  /**
   * Builds a menu link from a definition.
   *
   * @param array<string, mixed> $definition
   *   The plugin definition.
   *
   * @return \Drupal\jpf_utils\Plugin\Menu\PublicMenuLink
   *   The menu link.
   */
  private function buildLink(array $definition): PublicMenuLink {
    $definition += ['route_parameters' => [], 'options' => [], 'url' => '', 'title' => 'Link'];

    return new PublicMenuLink([], 'test', $definition, $this->createStub(StaticMenuLinkOverridesInterface::class));
  }

  #[Test]
  #[TestDox('getUrlObject() turns a routed link into an unrouted one on the same path, with path processing')]
  public function getUrlObjectUnroutesRoutedLinks(): void {
    $url_generator = $this->createStub(UrlGeneratorInterface::class);
    $url_generator->method('getPathFromRoute')->willReturnMap([
      ['view.lotto_stats_balls.page', [], 'lotto-stats-balls'],
    ]);
    $container = new ContainerBuilder();
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);

    $url = $this->buildLink(['route_name' => 'view.lotto_stats_balls.page'])->getUrlObject(FALSE);

    $this->assertFalse($url->isRouted());
    $this->assertSame('base:/lotto-stats-balls', $url->getUri());
    $this->assertTrue($url->getOption('path_processing'));
  }

  #[Test]
  #[TestDox('getUrlObject() keeps unrouted links as they are')]
  public function getUrlObjectKeepsUnroutedLinks(): void {
    $url = $this->buildLink(['route_name' => '', 'url' => 'https://example.com'])->getUrlObject(FALSE);

    $this->assertFalse($url->isRouted());
    $this->assertSame('https://example.com', $url->getUri());
    $this->assertNull($url->getOption('path_processing'));
  }

}
