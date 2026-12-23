<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_store\Services\Schema;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Services\DayClockInterface;
use Drupal\jpf_views\Hook\JpfViewsHooks;
use Drupal\Tests\UnitTestCase;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(JpfViewsHooks::class)]
#[Group('Custom')]
#[TestDox('Views: JpfViewsHooks unit')]
final class JpfViewsHooksTest extends UnitTestCase {

  private JpfViewsHooks $hooks;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    // Cache::mergeContexts() validates the contexts.
    $cache_contexts_manager = $this->createStub(CacheContextsManager::class);
    $cache_contexts_manager->method('assertValidTokens')->willReturn(TRUE);
    $container->set('cache_contexts_manager', $cache_contexts_manager);
    \Drupal::setContainer($container);

    $day_clock = $this->createStub(DayClockInterface::class);
    $day_clock->method('secondsUntilTomorrow')->willReturn(3_600);

    $this->hooks = new JpfViewsHooks($day_clock, new Schema());
  }

  #[Test]
  #[TestDox('viewsData() declares each stats table as a base table keyed by ball')]
  public function viewsDataDeclaresBaseTables(): void {
    $data = $this->hooks->viewsData();

    $this->assertSame(array_values(SchemaInterface::LOTTO_STATS_TABLES), array_keys($data));
    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table_name) {
      $this->assertSame('ball', $data[$table_name]['table']['base']['field']);
      $this->assertSame('Lotto statistics', (string) $data[$table_name]['table']['group']);
    }
  }

  #[Test]
  #[TestDox('viewsData() declares the schema columns, the friends ones for the balls only')]
  public function viewsDataDeclaresSchemaColumns(): void {
    $data = $this->hooks->viewsData();

    $this->assertArrayHasKey('best_friend', $data[SchemaInterface::LOTTO_STATS_BALLS_TABLE]);
    $this->assertArrayNotHasKey('best_friend', $data[SchemaInterface::LOTTO_STATS_LUCKY_TABLE]);
    $this->assertSame('Best friend(s)', (string) $data[SchemaInterface::LOTTO_STATS_BALLS_TABLE]['best_friend']['title']);
  }

  #[Test]
  #[TestDox('viewsData() uses numeric handlers for numbers, string ones for texts')]
  public function viewsDataUsesHandlersByColumnType(): void {
    $table = $this->hooks->viewsData()[SchemaInterface::LOTTO_STATS_LUCKY_TABLE];

    $this->assertSame(
      ['field' => 'numeric', 'sort' => 'standard', 'filter' => 'numeric', 'argument' => 'numeric'],
      $this->handlers($table['percentage']),
    );
    $this->assertSame(
      ['field' => 'standard', 'sort' => 'standard', 'filter' => 'string', 'argument' => 'string'],
      $this->handlers($table['last']),
    );
  }

  #[Test]
  #[TestDox('viewsData() adds custom_last_date, custom_best_day and delta fields to each stats table')]
  public function viewsDataAddsComputedFields(): void {
    $data = $this->hooks->viewsData();

    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table_name) {
      foreach (['custom_last_date', 'custom_best_day', 'delta'] as $field) {
        $this->assertSame($field, $data[$table_name][$field]['field']['id'], "$table_name has $field.");
      }
    }
  }

  #[Test]
  #[TestDox('viewsPreRender() returns early when view id does not start with lotto_stats')]
  public function viewsPreRenderReturnsEarlyWhenViewIdDoesNotMatch(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('other_view');
    $view->element = [];

    $this->hooks->viewsPreRender($view);

    $this->assertArrayNotHasKey('#attached', $view->element);
  }

  #[Test]
  #[TestDox('viewsPreRender() appends jpf_views library when view id starts with lotto_stats')]
  public function viewsPreRenderAppendsLibraryWhenViewIdMatches(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('lotto_stats_balls');
    $view->element = [];

    $this->hooks->viewsPreRender($view);

    $this->assertContains('jpf_views/jpf_views', $view->element['#attached']['library']);
  }

  #[Test]
  #[TestDox('viewsPreRender() makes the stats views vary by timezone and expire at midnight (Delta column)')]
  public function viewsPreRenderExpiresStatsViewsAtMidnight(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('lotto_stats_lucky');
    $view->element = ['#cache' => ['contexts' => ['user.roles'], 'max-age' => 86_400]];

    $this->hooks->viewsPreRender($view);

    $this->assertSame(['user.roles', 'timezone'], $view->element['#cache']['contexts']);
    $this->assertSame(3_600, $view->element['#cache']['max-age']);
  }

  #[Test]
  #[TestDox('viewsPreRender() keeps a shorter max-age of the view')]
  public function viewsPreRenderKeepsShorterMaxAge(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('lotto_stats_balls');
    $view->element = [];

    $this->hooks->viewsPreRender($view);
    $this->assertSame(3_600, $view->element['#cache']['max-age']);

    $view->element['#cache']['max-age'] = 60;
    $this->hooks->viewsPreRender($view);
    $this->assertSame(60, $view->element['#cache']['max-age']);
    $this->assertNotSame(Cache::PERMANENT, $view->element['#cache']['max-age']);
  }

  #[Test]
  #[TestDox('viewsPreRender() returns early when view id() returns null')]
  public function viewsPreRenderReturnsEarlyWhenIdIsNull(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn(NULL);
    $view->element = [];

    $this->hooks->viewsPreRender($view);

    $this->assertArrayNotHasKey('#attached', $view->element);
  }

  /**
   * Gets the handler IDs of the views data of a column.
   *
   * @param array<string, mixed> $column
   *   The views data of the column.
   *
   * @return array<string, mixed>
   *   The handler IDs, keyed by handler type.
   */
  private function handlers(array $column): array {
    return array_map(
      static fn (array $handler): mixed => $handler['id'],
      array_intersect_key($column, array_flip(['field', 'sort', 'filter', 'argument'])),
    );
  }

}
