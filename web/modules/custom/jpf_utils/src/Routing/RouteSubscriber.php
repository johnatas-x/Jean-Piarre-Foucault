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
   * Route of the Python app, proxied by Nginx (no Drupal controller).
   */
  final public const string PYTHON_ROUTE = 'jpf_utils.python';

  /**
   * {@inheritdoc}
   */
  protected function buildRoutes(): RouteCollection {
    $collection = new RouteCollection();
    $collection->add(
      self::PYTHON_ROUTE,
      new Route('/algo', requirements: ['_permission' => 'administer site configuration']),
    );

    return $collection;
  }

}
