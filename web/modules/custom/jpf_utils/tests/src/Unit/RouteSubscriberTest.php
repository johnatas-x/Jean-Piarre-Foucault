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
