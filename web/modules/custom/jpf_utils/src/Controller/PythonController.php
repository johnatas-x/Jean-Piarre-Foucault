<?php

declare(strict_types=1);

namespace Drupal\jpf_utils\Controller;

use Drupal\Core\Routing\Attribute\Route;
use Drupal\jpf_utils\Routing\RouteSubscriber;
use Symfony\Component\HttpFoundation\Response;

/**
 * Access check of the Python app (proxied by Nginx).
 */
final readonly class PythonController {

  /**
   * Access check called by Nginx (auth_request): 204 when granted.
   *
   * Drupal checks the route permission and answers 403 otherwise.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The empty response, never cached.
   */
  #[Route(
    path: '/algo-access',
    name: 'jpf_utils.python_access',
    requirements: ['_permission' => RouteSubscriber::PYTHON_PERMISSION],
    options: ['no_cache' => TRUE],
  )]
  public function access(): Response {
    return new Response('', Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store, private']);
  }

}
