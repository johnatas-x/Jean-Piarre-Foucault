<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Core\Routing\RouteBuildEvent;
use Drupal\jpf_utils\Routing\RouteSubscriber;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteSubscriber::class)]
#[Group('Custom')]
#[TestDox('Utils: RouteSubscriber unit')]
final class RouteSubscriberTest extends UnitTestCase {

  #[Test]
  #[TestDox('Builds the /algo route of the Python app, restricted to site administrators')]
  public function buildsPythonRoute(): void {
    $collection = new RouteCollection();

    new RouteSubscriber()->onBuildRoutes(new RouteBuildEvent($collection));

    $route = $collection->get(RouteSubscriber::PYTHON_ROUTE);
    $this->assertNotNull($route);
    $this->assertSame('/algo', $route->getPath());
    $this->assertSame(['_permission' => 'administer site configuration'], $route->getRequirements());
    $this->assertSame([], $route->getDefaults());
  }

}
