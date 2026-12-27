<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_theme\Kernel;

use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Error\RuntimeError;

#[CoversNothing]
#[Group('Custom')]
#[TestDox('Theme: SDC components and template overrides kernel')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
final class JpfThemeComponentsKernelTest extends KernelTestBase {

  /**
   * The theme under test.
   */
  private const string THEME = 'jpf_theme';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'language',
    'locale',
    'potx',
    'drush_batch_bar',
    'jpf_utils',
    'jpf_store',
    'jpf_home',
    'jpf_stats',
    'jpf_algo',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUpEnvironment(): void {
    $this->installConfig(['system']);
    $this->container->get('theme_installer')->install([self::THEME]);
    $this->config('system.theme')->set('default', self::THEME)->save();

    // Installing a theme rebuilds the container.
    $this->container = \Drupal::getContainer();
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $active_theme = $this->container->get('theme.initialization')->initTheme(self::THEME);
    $this->container->get('theme.manager')->setActiveTheme($active_theme);
  }

  #[Test]
  #[TestDox('Classic ball renders an accessible image with its number')]
  public function classicBall(): void {
    $ball = $this->renderComponent('ball', ['number' => 7])->filter('span.ball');

    $this->assertCount(1, $ball);
    $this->assertSame('ball ball--classic ball--default', $ball->attr('class'));
    $this->assertSame('img', $ball->attr('role'));
    $this->assertSame('Ball 7', $ball->attr('aria-label'));
    $this->assertSame('7', $ball->filter('.ball__number[aria-hidden="true"]')->text());
  }

  #[Test]
  #[TestDox('Lucky small ball has its variant, size and label')]
  public function luckySmallBall(): void {
    $ball = $this->renderComponent('ball', ['number' => 4, 'variant' => 'lucky', 'size' => 'small'])->filter('span.ball');

    $this->assertSame('ball ball--lucky ball--small', $ball->attr('class'));
    $this->assertSame('Lucky ball 4', $ball->attr('aria-label'));
  }

  #[Test]
  #[TestDox('Ball out of range is rejected by the props schema')]
  public function invalidBall(): void {
    $this->expectException(RuntimeError::class);
    $this->expectExceptionMessageMatches('/\\[jpf_theme:ball\\/number\\] Must have a minimum value/');

    $this->renderComponent('ball', ['number' => 0]);
  }

  #[Test]
  #[TestDox('Ball list skips empty balls, renders the lucky ball last and exposes the balls count')]
  public function ballList(): void {
    $list = $this->renderComponent('ball-list', [
      'balls' => [3, NULL, 13, 27],
      'lucky' => 8,
      'size' => 'small',
    ])->filter('ul.ball-list');

    $this->assertSame('Balls', $list->attr('aria-label'));
    $this->assertSame('--jpf-ball-count: 4', $list->attr('style'));
    $this->assertCount(4, $list->filter('li.ball-list__item'));
    $this->assertCount(4, $list->filter('.ball--small'));
    $this->assertSame('Lucky ball 8', $list->filter('li.ball-list__item')->last()->filter('.ball--lucky')->attr('aria-label'));
  }

  #[Test]
  #[TestDox('Ball list without lucky ball has no lucky item')]
  public function ballListWithoutLucky(): void {
    $list = $this->renderComponent('ball-list', ['balls' => [1, 2], 'label' => 'Draw'])->filter('ul.ball-list');

    $this->assertSame('Draw', $list->attr('aria-label'));
    $this->assertCount(2, $list->filter('.ball--classic'));
    $this->assertCount(0, $list->filter('.ball--lucky'));
  }

  #[Test]
  #[TestDox('Tag renders its label and variant')]
  public function tag(): void {
    $tag = $this->renderComponent('tag', ['label' => 'Today', 'variant' => 'gold'])->filter('span.tag');

    $this->assertSame('tag tag--gold', $tag->attr('class'));
    $this->assertSame('Today', $tag->text());
  }

  #[Test]
  #[TestDox('Featured card has a decorative star, custom heading level and meta')]
  public function featuredCard(): void {
    $card = $this->renderComponent(
      'card',
      ['title' => 'Next prediction', 'featured' => TRUE, 'heading_level' => 3],
      ['meta' => ['#markup' => 'Monday'], 'content' => ['#markup' => '<p>Body</p>']],
    )->filter('article.card');

    $this->assertStringContainsString('card--featured', (string) $card->attr('class'));
    $this->assertSame('Next prediction', trim($card->filter('h3.card__title')->text()));
    $this->assertSame('true', $card->filter('h3 svg.icon--star')->attr('aria-hidden'));
    $this->assertSame('Monday', trim($card->filter('.card__meta')->text()));
    $this->assertSame('Body', $card->filter('.card__content p')->text());
  }

  #[Test]
  #[TestDox('Default card has an h2, no star and no meta')]
  public function defaultCard(): void {
    $card = $this->renderComponent('card', ['title' => 'Last draw'])->filter('article.card');

    $this->assertSame('card', $card->attr('class'));
    $this->assertCount(1, $card->filter('h2.card__title'));
    $this->assertCount(0, $card->filter('svg'));
    $this->assertCount(0, $card->filter('.card__meta'));
  }

  #[Test]
  #[TestDox('Motion toggle is a toggle button with a constant label, hidden until its script runs')]
  public function motionToggle(): void {
    $button = $this->renderComponent('motion-toggle', [])->filter('button.motion-toggle');

    $this->assertSame('button', $button->attr('type'));
    $this->assertSame('false', $button->attr('aria-pressed'));
    $this->assertNotNull($button->attr('hidden'));
    $this->assertSame('Pause the animations', trim($button->filter('.motion-toggle__label')->text()));
    $this->assertCount(1, $button->filter('.motion-toggle__pause svg'));
    $this->assertCount(1, $button->filter('.motion-toggle__play svg'));
    $this->assertSame('Pause', $this->renderComponent('motion-toggle', ['label' => 'Pause'])->filter('.motion-toggle__label')->text());
  }

  #[Test]
  #[TestDox('Jackpot card has the jackpot variant class')]
  public function jackpotCard(): void {
    $card = $this->renderComponent('card', ['title' => 'Jackpot', 'variant' => 'jackpot'])->filter('article.card');

    $this->assertSame('card card--jackpot', $card->attr('class'));
  }

  #[Test]
  #[TestDox('Confetti renders the given count of decorative pieces')]
  public function confetti(): void {
    $confetti = $this->renderComponent('confetti', ['count' => 5])->filter('div.confetti');

    $this->assertSame('true', $confetti->attr('aria-hidden'));
    $this->assertCount(5, $confetti->filter('i.confetti__piece'));
    $this->assertSame('--x: 37%; --delay: 1.3s; --duration: 3.9s; --spin: -353deg', $confetti->filter('i')->first()->attr('style'));
  }

  #[Test]
  #[TestDox('Link card renders the link, description and current state')]
  public function linkCard(): void {
    $link = $this->renderComponent('link-card', [
      'url' => '/algo/v5/',
      'title' => 'v5',
      'description' => 'Current version',
      'current' => TRUE,
    ])->filter('a.link-card');

    $this->assertSame('/algo/v5/', $link->attr('href'));
    $this->assertStringContainsString('link-card--current', (string) $link->attr('class'));
    $this->assertSame('v5', $link->filter('.link-card__title')->text());
    $this->assertSame('Current version', $link->filter('.link-card__description')->text());
  }

  #[Test]
  #[TestDox('Brand logo is decorative when the site name is displayed')]
  public function brand(): void {
    $brand = $this->renderComponent('brand', [
      'url' => '/',
      'site_name' => 'Jean-Piarre Foucault',
      'site_slogan' => 'Lotto',
      'logo' => '/logo.svg',
    ])->filter('a.brand');

    $this->assertSame('home', $brand->attr('rel'));
    $this->assertSame('', $brand->filter('img.brand__logo')->attr('alt'));
    $this->assertSame('Jean-Piarre Foucault', $brand->filter('.brand__name')->text());
    $this->assertSame('Lotto', $brand->filter('.brand__slogan')->text());
  }

  #[Test]
  #[TestDox('Brand highlights a text in the site name and slogan, case-insensitive')]
  public function brandHighlight(): void {
    $brand = $this->renderComponent('brand', [
      'url' => '/',
      'site_name' => 'Jean-Piarre Foucault',
      'site_slogan' => 'IA & Jiacques',
      'highlight' => 'ia',
    ])->filter('a.brand');

    $this->assertSame(['ia'], $brand->filter('.brand__name .brand__highlight')->each(static fn (Crawler $node): string => $node->text()));
    $this->assertSame('Jean-Piarre Foucault', $brand->filter('.brand__name')->text());
    $this->assertSame(['IA', 'ia'], $brand->filter('.brand__slogan .brand__highlight')->each(static fn (Crawler $node): string => $node->text()));
    $this->assertSame('IA & Jiacques', $brand->filter('.brand__slogan')->text());
  }

  #[Test]
  #[TestDox('Brand logo has an alternative text without site name')]
  public function brandLogoOnly(): void {
    $brand = $this->renderComponent('brand', ['url' => '/', 'logo' => '/logo.svg'])->filter('a.brand');

    $this->assertSame('Home', $brand->filter('img')->attr('alt'));
    $this->assertCount(0, $brand->filter('.brand__text'));
  }

  #[Test]
  #[TestDox('Main navigation flags the current page link and the active trail')]
  public function mainNav(): void {
    $nav = $this->renderComponent('main-nav', [
      'items' => [
        ['title' => 'Home', 'url' => '/', 'in_active_trail' => TRUE, 'current' => TRUE],
        ['title' => 'Stats', 'url' => '/stats', 'in_active_trail' => TRUE, 'current' => FALSE],
        ['title' => 'Algo', 'url' => '/algo', 'in_active_trail' => FALSE],
      ],
    ])->filter('nav.main-nav');

    $this->assertSame('Main navigation', $nav->attr('aria-label'));
    $this->assertCount(3, $nav->filter('a.main-nav__link'));
    $this->assertSame('/', $nav->filter('a[aria-current="page"]')->attr('href'));
    $this->assertSame('/stats', $nav->filter('a[aria-current="true"]')->attr('href'));
    $this->assertCount(2, $nav->filter('a[aria-current]'));
  }

  #[Test]
  #[TestDox('Site header and footer render their slot')]
  public function headerAndFooter(): void {
    $header = $this->renderComponent('site-header', [], ['content' => ['#markup' => 'Header content']]);
    $footer = $this->renderComponent('site-footer', ['legal' => 'Legal'], ['content' => ['#markup' => 'Footer content']]);

    $this->assertSame('Header content', trim($header->filter('header.site-header .site-header__inner')->text()));
    $this->assertStringContainsString('Footer content', $footer->filter('footer.site-footer .site-footer__inner')->text());
    $this->assertSame('Legal', $footer->filter('.site-footer__legal')->text());
  }

  #[Test]
  #[TestDox('Compared ball list greys out missed balls with an explicit label')]
  public function comparedBallList(): void {
    $list = $this->renderComponent('ball-list', [
      'balls' => [3, 13, 27],
      'lucky' => 8,
      'matches' => [13],
      'lucky_matched' => FALSE,
    ]);

    $this->assertCount(1, $list->filter('.ball--matched'));
    $this->assertCount(3, $list->filter('.ball--missed'));
    $this->assertSame('Ball 13 (matched)', $list->filter('.ball--classic.ball--matched')->attr('aria-label'));
    $this->assertSame('Ball 3 (missed)', $list->filter('.ball--classic.ball--missed')->attr('aria-label'));
    $this->assertSame('Lucky ball 8 (missed)', $list->filter('.ball--lucky')->attr('aria-label'));
  }

  #[Test]
  #[TestDox('Ball list without matches does not compare')]
  public function uncomparedBallList(): void {
    $list = $this->renderComponent('ball-list', ['balls' => [3, 13], 'lucky' => 8]);

    $this->assertCount(0, $list->filter('.ball--matched, .ball--missed'));
  }

  #[Test]
  #[TestDox('Tabs render their heading, variant and items')]
  public function tabs(): void {
    $tabs = $this->renderComponent(
      'tabs',
      ['label' => 'Primary tabs', 'variant' => 'secondary'],
      ['items' => ['#markup' => '<li class="tabs__item is-active"><a href="/a">A</a></li>']],
    )->filter('nav.tabs');

    $this->assertStringContainsString('tabs--secondary', (string) $tabs->attr('class'));
    $this->assertSame('Primary tabs', $tabs->filter('h2.visually-hidden')->text());
    $this->assertCount(1, $tabs->filter('ul.tabs__list > li.tabs__item.is-active'));
  }

  #[Test]
  #[TestDox('Stat bar exposes a capped ratio and the rounded value')]
  public function statBar(): void {
    $bar = $this->renderComponent('stat-bar', ['value' => 8.6176, 'max' => 15])->filter('.stat-bar');
    $full = $this->renderComponent('stat-bar', ['value' => 20, 'max' => 15])->filter('.stat-bar');

    $this->assertSame('--jpf-stat-ratio: 57.45%', $bar->attr('style'));
    // English typography (French one in the translation: "8,6 %").
    $this->assertSame('8.6%', $bar->filter('.stat-bar__value')->text());
    $this->assertSame('--jpf-stat-ratio: 100%', $full->attr('style'));
  }

  #[Test]
  #[TestDox('Stat list renders its heading and a labelled stat bar per item')]
  public function statList(): void {
    $list = $this->renderComponent('stat-list', [
      'title' => 'Balls',
      'heading_level' => 4,
      'items' => [['label' => 'Best day', 'value' => 19.1165], ['label' => 'Delay', 'value' => 80.8835]],
    ])->filter('.stat-list');

    $this->assertSame('Balls', $list->filter('h4.stat-list__title')->text());
    $this->assertSame(['Best day', 'Delay'], $list->filter('dt')->each(static fn (Crawler $term): string => $term->text()));
    $this->assertSame(
      ['19.1%', '80.9%'],
      $list->filter('dd .stat-bar__value')->each(static fn (Crawler $value): string => $value->text()),
    );
    $this->assertCount(0, $this->renderComponent('stat-list', ['items' => []])->filter('.stat-list__title'));
  }

  #[Test]
  #[TestDox('Algorithm version page renders the weights of the last prediction in a card, none without weights')]
  public function algoVersionWeights(): void {
    $prediction = ['draw_id' => 1119, 'balls' => [13, 18, 21, 36, 49], 'lucky' => 2, 'weights' => []];
    $without_weights = ['#theme' => 'jpf_algo_version', '#version' => 'v5', '#prediction' => $prediction];
    $renderer = $this->container->get('renderer');
    $this->assertCount(0, new Crawler((string) $renderer->renderInIsolation($without_weights))->filter('.algo-weights'));

    $prediction['weights'] = [
      ['title' => 'Balls', 'criteria' => [['label' => 'Best day', 'value' => 19.1], ['label' => 'Delay', 'value' => 80.9]]],
      ['title' => 'Lucky ball', 'criteria' => [['label' => 'Best day', 'value' => 100.0]]],
    ];
    $element = ['#theme' => 'jpf_algo_version', '#version' => 'v5', '#prediction' => $prediction];
    $card = new Crawler((string) $renderer->renderInIsolation($element))->filter('.algo-weights article.card');

    $this->assertContains('jpf_theme/algo', $element['#attached']['library'] ?? []);
    $this->assertSame('Criteria weights', trim($card->filter('h2.card__title')->text()));
    $this->assertSame(
      ['Balls', 'Lucky ball'],
      $card->filter('.algo-weights__drums h3.stat-list__title')->each(static fn (Crawler $title): string => $title->text()),
    );
    $this->assertSame(
      ['19.1%', '80.9%', '100.0%'],
      $card->filter('.stat-bar__value')->each(static fn (Crawler $value): string => $value->text()),
    );
  }

  #[Test]
  #[TestDox('Error message renders the code, title and back link')]
  public function errorMessage(): void {
    $error = $this->renderComponent('error-message', [
      'code' => 404,
      'title' => 'Page not found',
      'message' => 'Nothing here.',
    ])->filter('.error-message');

    $this->assertSame('404', $error->filter('.error-message__code')->text());
    $this->assertSame('Page not found', $error->filter('h1')->text());
    $this->assertSame('Nothing here.', $error->filter('.error-message__text')->text());
    $this->assertSame('/', $error->filter('a.button')->attr('href'));
  }

  #[Test]
  #[TestDox('Error message with a main action shows it first and the home link as secondary')]
  public function errorMessageWithAction(): void {
    $error = $this->renderComponent('error-message', [
      'code' => 403,
      'title' => 'Restricted access',
      'action_url' => '/user/login?destination=/algo',
      'action_label' => 'Log in',
    ])->filter('.error-message');

    $this->assertSame('/user/login?destination=/algo', $error->filter('a.button')->attr('href'));
    $this->assertSame('Log in', $error->filter('a.button')->text());
    $this->assertSame('/', $error->filter('a.error-message__home')->attr('href'));
  }

  #[Test]
  #[TestDox('Language switcher shows language codes, accessible names = code and native name (not the labels)')]
  public function languageSwitcher(): void {
    // Configurable labels, in the interface language: not the native names.
    $element = [
      '#theme' => 'links__language_block',
      '#links' => [
        'fr' => ['title' => 'French', 'url' => Url::fromUri('base:/fr'), 'attributes' => ['class' => ['language-link']]],
        'en' => ['title' => 'Anglais', 'url' => Url::fromUri('base:/en'), 'attributes' => ['class' => ['language-link']]],
        'xx' => ['title' => 'Custom', 'url' => Url::fromUri('base:/xx'), 'attributes' => ['class' => ['language-link']]],
      ],
    ];
    $nav = new Crawler((string) $this->container->get('renderer')->renderInIsolation($element))->filter('nav.language-switcher');

    $this->assertSame('Language', $nav->attr('aria-label'));
    $this->assertCount(3, $nav->filter('li.language-switcher__item'));
    $links = $nav->filter('a.language-link');
    $this->assertSame('FR', $links->eq(0)->text());
    // Label in name: the visible code first.
    $this->assertSame('FR – Français', $links->eq(0)->attr('aria-label'));
    $this->assertSame('fr', $links->eq(0)->attr('lang'));
    $this->assertSame('EN – English', $links->eq(1)->attr('aria-label'));
    $this->assertSame('XX – Custom', $links->eq(2)->attr('aria-label'), 'Label of a non-standard language.');
  }

  #[Test]
  #[TestDox('Homepage override renders non-empty sections as cards, next prediction featured')]
  public function homepageOverride(): void {
    $crawler = $this->renderHomepage([
      '#next_predict' => ['balls' => [1, 2, 3, 4, 5], 'lucky' => 6],
      '#last_draw' => ['balls' => [7, 8, 9, 10, 11], 'lucky' => 2],
      '#last_draw_date' => mktime(0, 0, 0, 12, 16, 2026),
      '#next_draw_date' => mktime(0, 0, 0, 12, 19, 2026),
    ]);

    $cards = $crawler->filter('.homepage article.card');
    $this->assertCount(2, $cards);
    $this->assertStringContainsString('card--featured', (string) $cards->first()->attr('class'));
    $this->assertSame('Next prediction', trim($cards->first()->filter('.card__title')->text()));
    $this->assertSame('Saturday 19/12/2026', $cards->first()->filter('.card__meta .tag--gold')->text());
    $this->assertSame('2026-12-16', $cards->last()->filter('.card__meta time')->attr('datetime'));
    $this->assertCount(6, $cards->last()->filter('.ball'));
  }

  #[Test]
  #[TestDox('Homepage override counts the good numbers of the last prediction and greys out the missed ones')]
  public function homepageMatches(): void {
    $crawler = $this->renderHomepage([
      '#last_draw' => ['balls' => [7, 8, 9, 10, 11], 'lucky' => 2],
      '#last_predict' => ['balls' => [1, 8, 9, 20, 30], 'lucky' => 2],
    ]);

    $prediction = $crawler->filter('.homepage article.card')->last();
    $this->assertSame('2 good numbers + lucky ball', trim($prediction->filter('.card__meta .tag')->text()));
    $this->assertCount(3, $prediction->filter('.ball--matched'));
    $this->assertCount(3, $prediction->filter('.ball--missed'));
    $this->assertCount(0, $crawler->filter('.homepage--jackpot, .confetti, .card--jackpot, .motion-toggle'));
  }

  #[Test]
  #[TestDox('Homepage override renders the jackpot as the first card (hero) with confetti')]
  public function homepageJackpot(): void {
    $crawler = $this->renderHomepage([
      '#next_predict' => ['balls' => [1, 2, 3, 4, 5], 'lucky' => 6],
      '#last_draw' => ['balls' => [7, 8, 9, 10, 11], 'lucky' => 2],
      '#last_predict' => ['balls' => [11, 10, 9, 8, 7], 'lucky' => 2],
    ]);

    $this->assertCount(1, $crawler->filter('.homepage.homepage--jackpot'));
    $this->assertCount(40, $crawler->filter('.homepage .confetti i'));
    // Pause of the infinite animations (WCAG 2.2.2), before the hero.
    $this->assertCount(1, $crawler->filter('.homepage > .homepage__motion > button.motion-toggle'));
    $cards = $crawler->filter('.homepage article.card');
    $this->assertCount(3, $cards);
    $jackpot = $cards->first();
    $this->assertStringContainsString('card--jackpot', (string) $jackpot->attr('class'));
    $this->assertSame('Jackpot', trim($jackpot->filter('.card__title')->text()));
    $this->assertSame('Congratulations, you are a millionaire!', trim($jackpot->filter('.card__meta')->text()));
    $this->assertCount(0, $jackpot->filter('.tag'));
    $this->assertCount(6, $jackpot->filter('.ball--matched'));
    $this->assertSame('Last draw', trim($cards->last()->filter('.card__title')->text()));
  }

  /**
   * Results of the last prediction and the expected tag color.
   *
   * @return array<string, array{int, bool, string}>
   *   Good numbers count, lucky ball matched, expected tag variant.
   */
  public static function resultColorProvider(): array {
    return [
      '0/0 no gain' => [0, FALSE, 'red'],
      '1/0 no gain' => [1, FALSE, 'red'],
      '0/1 refund' => [0, TRUE, 'blue'],
      '1/1 refund' => [1, TRUE, 'blue'],
      '2/0 small gain' => [2, FALSE, 'green'],
      '3/1 small gain' => [3, TRUE, 'green'],
      '4/0 good gain' => [4, FALSE, 'gold'],
      '5/0 good gain' => [5, FALSE, 'gold'],
    ];
  }

  /**
   * Tests the tag color of the last prediction.
   *
   * @param int $matches
   *   The number of good numbers.
   * @param bool $lucky
   *   Whether the lucky ball is matched.
   * @param string $variant
   *   The expected tag variant.
   */
  #[Test]
  #[TestDox('Homepage override colors the last prediction tag by result')]
  #[DataProvider('resultColorProvider')]
  public function homepageResultColor(int $matches, bool $lucky, string $variant): void {
    $draw = [7, 8, 9, 10, 11];
    $prediction = [...array_slice($draw, 0, $matches), ...array_slice([20, 21, 22, 23, 24], $matches)];

    $prediction_lucky = $lucky
      ? 2
      : 3;
    $crawler = $this->renderHomepage([
      '#last_draw' => ['balls' => $draw, 'lucky' => 2],
      '#last_predict' => ['balls' => $prediction, 'lucky' => $prediction_lucky],
    ]);

    $this->assertSame($variant, $crawler->filter('.homepage article.card')->last()->filter('.card__meta .tag')->attr('data-component-variant'));
  }

  /**
   * Renders the homepage theme hook.
   *
   * @param array<string, mixed> $variables
   *   The render array variables (#last_draw, #next_predict…).
   *
   * @return \Symfony\Component\DomCrawler\Crawler
   *   The crawler on the rendered markup.
   */
  private function renderHomepage(array $variables): Crawler {
    $element = ['#theme' => 'homepage', ...$variables];
    $crawler = new Crawler((string) $this->container->get('renderer')->renderInIsolation($element));

    $this->assertContains('jpf_theme/homepage', $element['#attached']['library'] ?? []);

    return $crawler;
  }

  /**
   * Renders a component of the theme.
   *
   * @param string $id
   *   The component machine name (without the theme prefix).
   * @param array<string, mixed> $props
   *   The component props.
   * @param array<string, mixed> $slots
   *   The component slots.
   *
   * @return \Symfony\Component\DomCrawler\Crawler
   *   The crawler on the rendered markup.
   */
  private function renderComponent(string $id, array $props = [], array $slots = []): Crawler {
    $element = [
      '#type' => 'component',
      '#component' => self::THEME . ':' . $id,
      '#props' => $props,
      '#slots' => $slots,
    ];

    return new Crawler((string) $this->container->get('renderer')->renderInIsolation($element));
  }

}
