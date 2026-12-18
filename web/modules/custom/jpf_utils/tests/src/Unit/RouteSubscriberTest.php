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
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteSubscriber::class)]
#[Group('Custom')]
#[TestDox('Utils: RouteSubscriber unit')]
final class RouteSubscriberTest extends UnitTestCase {

  #[Test]
  #[TestDox('Builds the /algo routes of the Python app, restricted to site administrators, without controller')]
  public function buildsPythonRoutes(): void {
    $collection = new RouteCollection();

    new RouteSubscriber()->onBuildRoutes(new RouteBuildEvent($collection));

    $route = $collection->get(RouteSubscriber::PYTHON_ROUTE);
    $this->assertNotNull($route);
    $this->assertSame('/algo', $route->getPath());
    $this->assertSame(['_permission' => 'administer site configuration'], $route->getRequirements());
    $this->assertNull($route->getDefault('_controller'));

    $sub_route = $collection->get(RouteSubscriber::PYTHON_SUB_ROUTE);
    $this->assertNotNull($sub_route);
    $this->assertSame('/algo/{path}', $sub_route->getPath());
    $this->assertSame(['path' => '.+', '_permission' => 'administer site configuration'], $sub_route->getRequirements());
    $this->assertNull($sub_route->getDefault('_controller'));
  }


  #[Test]
  #[TestDox('Denies the password reset request routes, keeps the one-time login ones')]
  public function deniesPasswordRequestRoutes(): void {
    $collection = new RouteCollection();
    foreach (['user.pass', 'user.pass.http', 'user.reset.login'] as $name) {
      $collection->add($name, new Route('/' . $name, [], ['_access' => 'TRUE']));
    }

    new RouteSubscriber()->onAlterRoutes(new RouteBuildEvent($collection));

    $this->assertSame(['_access' => 'FALSE'], $collection->get('user.pass')?->getRequirements());
    $this->assertSame(['_access' => 'FALSE'], $collection->get('user.pass.http')?->getRequirements());
    $this->assertSame(['_access' => 'TRUE'], $collection->get('user.reset.login')?->getRequirements());
  }

}
