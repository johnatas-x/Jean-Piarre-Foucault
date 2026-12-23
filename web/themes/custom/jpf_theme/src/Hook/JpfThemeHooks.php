<?php

declare(strict_types=1);

namespace Drupal\jpf_theme\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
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
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   */
  public function __construct(
    private RequestStack $requestStack,
    private AccountInterface $currentUser,
    private MenuLinkManagerInterface $menuLinkManager,
    private LanguageManagerInterface $languageManager,
  ) {}

  /**
   * Implements hook_preprocess_HOOK() for menu templates.
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? NULL) !== 'main') {
      return;
    }

    // On every page: the error pages and the pages without main menu link
    // (e.g. user login) share the same empty active trail, their cache entry
    // (by active trail) must not be shared. The current link depends on it.
    $variables['#cache']['contexts'][] = 'url.path';
    $main_request = $this->requestStack->getMainRequest();
    $path = $this->requestedPath($main_request);
    // On an error page (403, 404), the route is the error one: the active
    // trail is rebuilt from the requested route, or path.
    $trail = $this->isErrorPage()
      ? $this->requestedTrail($main_request)
      : NULL;
    $items = is_array($variables['items'] ?? NULL)
      ? $variables['items']
      : [];

    foreach ($items as $id => $item) {
      $variables['items'][$id] = $this->mainMenuItem($id, $item, $path, $trail);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for links__language_block templates.
   */
  #[Hook('preprocess_links__language_block')]
  public function preprocessLinksLanguageBlock(array &$variables): void {
    $links = is_array($variables['links'] ?? NULL)
      ? $variables['links']
      : [];
    $standard_languages = $this->languageManager::getStandardLanguageList();

    // Native names for the accessible names: the configurable labels of the
    // languages are in the interface language.
    foreach (array_keys($links) as $langcode) {
      $native_name = $standard_languages[$langcode][1] ?? NULL;

      if (!is_string($native_name)) {
        continue;
      }

      $variables['links'][$langcode]['native_name'] = $native_name;
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for page templates.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    if (!$this->isErrorPage(Response::HTTP_FORBIDDEN) || $this->currentUser->isAuthenticated()) {
      return;
    }

    // Login URL coming back to the requested page: the error subrequest holds
    // its destination (base path and query included).
    $destination = $this->requestStack->getCurrentRequest()?->query->get('destination');

    if (!is_string($destination) || $destination === '') {
      return;
    }

    $variables['login_url'] = Url::fromRoute(
      'user.login',
      [],
      ['query' => ['destination' => $destination]],
    )->toString();
    $variables['#cache']['contexts'][] = 'url';
    $variables['#cache']['contexts'][] = 'user.roles:anonymous';
  }

  /**
   * Flags a main menu item: link of the current page, active trail.
   *
   * @param int|string $id
   *   The menu link ID.
   * @param mixed $item
   *   The menu item variables.
   * @param string $path
   *   The requested path (base path included).
   * @param list<string>|null $trail
   *   The active trail rebuilt on an error page, NULL otherwise.
   *
   * @return array<mixed>
   *   The menu item variables.
   */
  private function mainMenuItem(int|string $id, mixed $item, string $path, ?array $trail): array {
    $item = is_array($item)
      ? $item
      : [];
    $url = $item['url'] ?? NULL;
    // Link of the current page (aria-current="page"), its parents are only in
    // the active trail.
    $item['is_current'] = $url instanceof Url && $this->linkPath($url) === rtrim($path, '/');

    if ($trail !== NULL) {
      $item['in_active_trail'] = in_array($id, $trail, TRUE) || $this->isUnderPath($url, $path);
    }

    return $item;
  }

  /**
   * Gets the requested path, with the base path (as the links URLs).
   *
   * @param \Symfony\Component\HttpFoundation\Request|null $request
   *   The main request.
   *
   * @return string
   *   The path, empty without request.
   */
  private function requestedPath(?Request $request): string {
    return $request === NULL
      ? ''
      : $request->getBasePath() . $request->getPathInfo();
  }

  /**
   * Gets the main menu trail of the requested route.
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
   * Checks whether the current request renders an error page.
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
   * Checks whether a path is the one of a link or below (not the front page).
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

    $link_path = $this->linkPath($url);

    return $link_path !== '' && ($path === $link_path || str_starts_with($path, $link_path . '/'));
  }

  /**
   * Gets the path of a link, without trailing slash.
   *
   * @param \Drupal\Core\Url $url
   *   The link URL.
   *
   * @return string
   *   The path (base path included).
   */
  private function linkPath(Url $url): string {
    return rtrim($url->toString(), '/');
  }

}
