<?php

declare(strict_types=1);

namespace Drupal\jpf_theme\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Hook implementations for jpf_theme.
 */
final readonly class JpfThemeHooks {

  /**
   * The JpfThemeHooks constructor.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface $menuLinkManager
   *   The menu link manager.
   */
  public function __construct(
    private RequestStack $requestStack,
    private AccountInterface $currentUser,
    private MenuLinkManagerInterface $menuLinkManager,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for menu templates.
   *
   * On an error page (403, 404), the route is the error one: the active trail
   * of the main menu is rebuilt from the requested route, or path.
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? NULL) !== 'main' || !$this->isErrorPage()) {
      return;
    }

    $variables['#cache']['contexts'][] = 'url.path';
    $main_request = $this->requestStack->getMainRequest();
    $trail = $this->requestedTrail($main_request);

    $path = (string) $main_request?->getPathInfo();

    $items = is_array($variables['items'] ?? NULL)
      ? $variables['items']
      : [];

    foreach ($items as $id => $item) {
      $url = is_array($item)
        ? $item['url'] ?? NULL
        : NULL;
      $variables['items'][$id]['in_active_trail'] = in_array($id, $trail, TRUE) || $this->isUnderPath($url, $path);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for page templates.
   *
   * On a 403 for an anonymous user, adds the login URL coming back to the
   * requested page.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $exception = $this->requestStack->getCurrentRequest()?->attributes->get('exception');

    if (
      !$exception instanceof HttpExceptionInterface
      || $exception->getStatusCode() !== Response::HTTP_FORBIDDEN
      || $this->currentUser->isAuthenticated()
    ) {
      return;
    }

    $main_request = $this->requestStack->getMainRequest();

    if ($main_request === NULL) {
      return;
    }

    $query = $main_request->getQueryString();
    $destination = $query === NULL
      ? $main_request->getPathInfo()
      : $main_request->getPathInfo() . '?' . $query;

    $variables['login_url'] = Url::fromRoute(
      'user.login',
      [],
      ['query' => ['destination' => $destination]],
    )->toString();
    $variables['#cache']['contexts'][] = 'url';
    $variables['#cache']['contexts'][] = 'user.roles:anonymous';
  }

  /**
   * Main menu trail of the requested route.
   *
   * @param \Symfony\Component\HttpFoundation\Request|null $request
   *   The main request.
   *
   * @return list<string>
   *   The menu link IDs of the trail.
   */
  private function requestedTrail(?Request $request): array {
    $route_name = $request?->attributes->get('_route');

    if (!is_string($route_name)) {
      return [];
    }

    $raw_parameters = $request?->attributes->get('_raw_variables');
    $raw = $raw_parameters instanceof ParameterBag
      ? $raw_parameters->all()
      : [];
    $link = array_first($this->menuLinkManager->loadLinksByRoute($route_name, $raw, 'main'));

    if ($link === NULL) {
      return [];
    }

    return array_values(array_filter($this->menuLinkManager->getParentIds($link->getPluginId()), is_string(...)));
  }

  /**
   * Whether the current request renders an error page.
   *
   * @param int|null $status
   *   The expected status code, NULL for any error.
   *
   * @return bool
   *   TRUE on an error page (with the given status).
   */
  private function isErrorPage(?int $status = NULL): bool {
    $exception = $this->requestStack->getCurrentRequest()?->attributes->get('exception');

    return (
      $exception instanceof HttpExceptionInterface
      && ($status === NULL || $exception->getStatusCode() === $status)
    );
  }

  /**
   * Whether a path is the one of a link, or below it (front page excluded).
   *
   * @param mixed $url
   *   The link URL.
   * @param string $path
   *   The requested path.
   *
   * @return bool
   *   TRUE when the path is the link one or a sub-path.
   */
  private function isUnderPath(mixed $url, string $path): bool {
    if (!$url instanceof Url || ($url->isRouted() && $url->getRouteName() === '<front>')) {
      return FALSE;
    }

    $link_path = rtrim($url->toString(), '/');

    return $link_path !== '' && ($path === $link_path || str_starts_with($path, $link_path . '/'));
  }

}
