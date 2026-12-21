<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Alters core routes (password reset requests disabled).
 */
final class RouteSubscriber extends RouteSubscriberBase {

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

}
