<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Defines the jpf_utils routes.
 */
final class RouteSubscriber extends RouteSubscriberBase {

  /**
   * Route of the Python app (menu links, 403 page), proxied by Nginx.
   */
  final public const string PYTHON_ROUTE = 'jpf_utils.python';

  /**
   * Route of the Python app sub-paths, proxied by Nginx.
   */
  final public const string PYTHON_SUB_ROUTE = 'jpf_utils.python_sub';

  /**
   * Permission required by the Python app.
   */
  final public const string PYTHON_PERMISSION = 'administer site configuration';

  /**
   * Password reset request routes, disabled (accounts managed by admins).
   *
   * The one-time login routes (user.reset.*) stay available: used by the
   * admins (e.g. drush user:login).
   */
  final public const array PASSWORD_REQUEST_ROUTES = ['user.pass', 'user.pass.http'];

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach (self::PASSWORD_REQUEST_ROUTES as $route_name) {
      $collection->get($route_name)?->setRequirements(['_access' => 'FALSE']);
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function buildRoutes(): RouteCollection {
    $collection = new RouteCollection();
    $requirements = ['_permission' => self::PYTHON_PERMISSION];

    // No controller: allowed requests are served by the Python app (Nginx);
    // Drupal only gets the denied ones (403 page, see .ddev/nginx/python.conf).
    $collection->add(self::PYTHON_ROUTE, new Route('/algo', requirements: $requirements));
    $collection->add(self::PYTHON_SUB_ROUTE, new Route('/algo/{path}', requirements: ['path' => '.+'] + $requirements));

    return $collection;
  }

}
