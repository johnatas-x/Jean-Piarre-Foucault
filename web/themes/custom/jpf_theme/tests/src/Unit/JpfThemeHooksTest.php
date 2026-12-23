<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_theme\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Menu\MenuLinkInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\jpf_theme\Hook\JpfThemeHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(JpfThemeHooks::class)]
#[Group('Custom')]
#[TestDox('Theme: JpfThemeHooks unit')]
final class JpfThemeHooksTest extends UnitTestCase {

  /**
   * Builds the hooks for a page request ending in the given exception.
   *
   * @param \Throwable|null $exception
   *   The exception of the (sub)request rendering the page.
   * @param bool $authenticated
   *   Whether the current user is logged in.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface|null $menu_link_manager
   *   The menu link manager.
   * @param string $path
   *   The requested path.
   * @param string $base_path
   *   The base path of the installation.
   *
   * @return \Drupal\jpf_theme\Hook\JpfThemeHooks
   *   The hooks.
   */
  private function buildHooks(?\Throwable $exception, bool $authenticated = FALSE, ?MenuLinkManagerInterface $menu_link_manager = NULL, string $path = '/fr/lotto-stats-balls', string $base_path = ''): JpfThemeHooks {
    $request_stack = new RequestStack();
    $main_request = Request::create($base_path . $path, 'GET', ['order' => 'count'], [], [], [
      'SCRIPT_NAME' => $base_path . '/index.php',
      'SCRIPT_FILENAME' => '/var/www/html/web/index.php',
    ]);
    $main_request->attributes->set('_route', 'view.lotto_stats_lucky.page');
    $main_request->attributes->set('_raw_variables', new ParameterBag(['view_id' => 'lotto_stats_lucky', 'display_id' => 'page']));
    $request_stack->push($main_request);
    // Core adds the destination (base path included) to the error subrequest.
    $sub_request = Request::create('/system/403', 'GET', ['destination' => $base_path . $path . '?order=count']);
    $sub_request->attributes->set('exception', $exception);
    $request_stack->push($sub_request);

    $account = $this->createMock(AccountInterface::class);
    $account->method('isAuthenticated')->willReturn($authenticated);

    return new JpfThemeHooks(
      $request_stack,
      $account,
      $menu_link_manager ?? $this->createMock(MenuLinkManagerInterface::class),
      $this->createStub(LanguageManagerInterface::class),
    );
  }

  #[Test]
  #[TestDox('preprocessPage() adds a login URL coming back to the requested page on an anonymous 403')]
  public function preprocessPageAddsLoginUrlOnAnonymous403(): void {
    $url_generator = $this->createMock(UrlGeneratorInterface::class);
    $url_generator->expects($this->once())
      ->method('generateFromRoute')
      ->with('user.login', [], $this->callback(static fn (array $options): bool => $options['query'] === ['destination' => '/fr/lotto-stats-balls?order=count']))
      ->willReturn('/fr/user/login?destination=x');
    $container = new ContainerBuilder();
    $container->set('url_generator', $url_generator);
    \Drupal::setContainer($container);
    $variables = [];

    $this->buildHooks(new AccessDeniedHttpException())->preprocessPage($variables);

    $this->assertSame('/fr/user/login?destination=x', $variables['login_url']);
    $this->assertContains('url', $variables['#cache']['contexts']);
  }

  #[Test]
  #[TestDox('preprocessPage() adds nothing for a logged-in user, another error or a regular page')]
  public function preprocessPageIgnoresOtherCases(): void {
    foreach ([
      'logged-in 403' => $this->buildHooks(new AccessDeniedHttpException(), TRUE),
      '404' => $this->buildHooks(new NotFoundHttpException()),
      'regular page' => $this->buildHooks(NULL),
    ] as $case => $hooks) {
      $variables = [];
      $hooks->preprocessPage($variables);
      $this->assertSame([], $variables, (string) $case);
    }
  }


  /**
   * Builds the main menu variables (Home, Statistics, Algorithms).
   *
   * @return array<string, mixed>
   *   The variables.
   */
  private function mainMenuVariables(): array {
    $url = function (string $path, bool $front = FALSE): Url {
      $url = $this->createMock(Url::class);
      $url->method('isRouted')->willReturn($front);
      $url->method('getRouteName')->willReturn('<front>');
      $url->method('toString')->willReturn($path);

      return $url;
    };

    return [
      'menu_name' => 'main',
      'items' => [
        'jpf_home.front' => ['url' => $url('/fr', TRUE), 'in_active_trail' => FALSE],
        'jpf_views.stats' => ['url' => $url('/fr/lotto-stats-balls'), 'in_active_trail' => FALSE],
        'jpf_algo.versions.main' => ['url' => $url('/algo'), 'in_active_trail' => FALSE],
      ],
    ];
  }

  /**
   * Gets the active items of menu variables.
   *
   * @param array<string, mixed> $variables
   *   The variables.
   *
   * @return list<string>
   *   The active item IDs.
   */
  private function activeItems(array $variables): array {
    return array_keys(array_filter($variables['items'], static fn (array $item): bool => $item['in_active_trail']));
  }

  #[Test]
  #[TestDox('preprocessMenu() rebuilds the main menu active trail from the requested route on an error page')]
  public function preprocessMenuUsesRequestedRoute(): void {
    $link = $this->createMock(MenuLinkInterface::class);
    $link->method('getPluginId')->willReturn('jpf_views.stats_lucky');
    $manager = $this->createMock(MenuLinkManagerInterface::class);
    $manager->method('loadLinksByRoute')
      ->with('view.lotto_stats_lucky.page', ['view_id' => 'lotto_stats_lucky', 'display_id' => 'page'], 'main')
      ->willReturn(['jpf_views.stats_lucky' => $link]);
    $manager->method('getParentIds')->with('jpf_views.stats_lucky')
      ->willReturn(['jpf_views.stats_lucky' => 'jpf_views.stats_lucky', 'jpf_views.stats' => 'jpf_views.stats']);
    $variables = $this->mainMenuVariables();

    $this->buildHooks(new AccessDeniedHttpException(), FALSE, $manager, '/fr/lotto-stats-lucky')->preprocessMenu($variables);

    $this->assertSame(['jpf_views.stats'], $this->activeItems($variables));
    $this->assertContains('url.path', $variables['#cache']['contexts']);
    // Parent of the requested page, not the current page.
    $this->assertFalse($variables['items']['jpf_views.stats']['is_current']);
  }

  #[Test]
  #[TestDox('preprocessMenu() falls back on the requested path (sub-paths included, front page excluded)')]
  public function preprocessMenuFallsBackOnPath(): void {
    $manager = $this->createMock(MenuLinkManagerInterface::class);
    $manager->method('loadLinksByRoute')->willReturn([]);
    $variables = $this->mainMenuVariables();

    $this->buildHooks(new AccessDeniedHttpException(), FALSE, $manager, '/algo/v5/')->preprocessMenu($variables);

    $this->assertSame(['jpf_algo.versions.main'], $this->activeItems($variables));
  }

  #[Test]
  #[TestDox('preprocessMenu() falls back on the requested path in a subdirectory installation')]
  public function preprocessMenuFallsBackOnPathWithBasePath(): void {
    $manager = $this->createMock(MenuLinkManagerInterface::class);
    $manager->method('loadLinksByRoute')->willReturn([]);
    $variables = $this->mainMenuVariables();
    // Links URLs with the base path.
    $url = $this->createMock(Url::class);
    $url->method('toString')->willReturn('/subdir/algo');
    $variables['items']['jpf_algo.versions.main']['url'] = $url;

    $this->buildHooks(new NotFoundHttpException(), FALSE, $manager, '/algo/v5', '/subdir')->preprocessMenu($variables);

    $this->assertSame(['jpf_algo.versions.main'], $this->activeItems($variables));
  }

  #[Test]
  #[TestDox('preprocessMenu() only varies the main menu by path outside error pages, other menus untouched')]
  public function preprocessMenuIgnoresRegularPages(): void {
    $variables = $this->mainMenuVariables();
    $this->buildHooks(NULL)->preprocessMenu($variables);
    $this->assertSame([], $this->activeItems($variables));
    // Same empty active trail as the error pages (e.g. user login): by path.
    $this->assertSame(['url.path'], $variables['#cache']['contexts']);
    // Link of the requested page (/fr/lotto-stats-balls).
    $this->assertSame(
      ['jpf_home.front' => FALSE, 'jpf_views.stats' => TRUE, 'jpf_algo.versions.main' => FALSE],
      array_map(static fn (array $item): bool => $item['is_current'], $variables['items']),
    );

    $other = ['menu_name' => 'footer', 'items' => []];
    $this->buildHooks(new AccessDeniedHttpException())->preprocessMenu($other);
    $this->assertSame(['menu_name' => 'footer', 'items' => []], $other);
  }

}
