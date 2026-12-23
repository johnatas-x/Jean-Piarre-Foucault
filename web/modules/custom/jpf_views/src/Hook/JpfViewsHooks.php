<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\SchemaDefinition\Column;
use Drupal\Core\Database\SchemaDefinition\ColumnType;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\jpf_store\Services\Schema;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Services\DayClock;
use Drupal\jpf_utils\Services\DayClockInterface;
use Drupal\views\ViewExecutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for jpf_views.
 */
final class JpfViewsHooks {

  use StringTranslationTrait;

  /**
   * The JpfViewsHooks constructor.
   *
   * @param \Drupal\jpf_utils\Services\DayClockInterface $dayClock
   *   The current day.
   * @param \Drupal\jpf_store\Services\SchemaInterface $schema
   *   The schema definitions of the custom tables.
   */
  public function __construct(
    #[Autowire(service: DayClock::class)]
    private readonly DayClockInterface $dayClock,
    #[Autowire(service: Schema::class)]
    private readonly SchemaInterface $schema,
  ) {}

  /**
   * Implements hook_views_data().
   */
  #[Hook('views_data')]
  public function viewsData(): array {
    $data = [];

    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table_name) {
      $title = $table_name === SchemaInterface::LOTTO_STATS_BALLS_TABLE
        ? $this->t('Statistics of the balls')
        : $this->t('Statistics of the lucky balls');
      $data[$table_name]['table'] = [
        'group' => $this->t('Lotto statistics'),
        'base' => [
          'field' => 'ball',
          'title' => $title,
          'weight' => 10,
        ],
      ];

      foreach ($this->schema->statsTableColumns($table_name) as $column) {
        $data[$table_name][$column->name] = $this->columnData($column);
      }

      $data[$table_name] += $this->computedFieldsData();
    }

    return $data;
  }

  /**
   * Implements hook_views_pre_render().
   */
  #[Hook('views_pre_render')]
  public function viewsPreRender(ViewExecutable $view): void {
    if (!is_string($view->id()) || !str_starts_with($view->id(), 'lotto_stats')) {
      return;
    }

    $view->element['#attached']['library'][] = 'jpf_views/jpf_views';
    // Delta column computed from today: by timezone, until midnight (the saved
    // cache metadata of the views only has a fixed max-age).
    $view->element['#cache']['contexts'][] = DayClockInterface::CACHE_CONTEXT;
    $max_age = $view->element['#cache']['max-age'] ?? NULL;
    $max_age = is_int($max_age)
      ? $max_age
      : Cache::PERMANENT;
    $view->element['#cache']['max-age'] = Cache::mergeMaxAges($max_age, $this->dayClock->secondsUntilTomorrow());
  }

  /**
   * Builds the views data of a column of a stats table.
   *
   * @param \Drupal\Core\Database\SchemaDefinition\Column $column
   *   The column.
   *
   * @return array<string, mixed>
   *   The views data of the column.
   */
  private function columnData(Column $column): array {
    $numeric = in_array($column->type, [ColumnType::Int, ColumnType::Float, ColumnType::Numeric], TRUE);
    $handler = $numeric
      ? 'numeric'
      : 'string';
    $field = $numeric
      ? 'numeric'
      : 'standard';

    return [
      'title' => $this->columnTitle($column->name),
      'field' => ['id' => $field],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => $handler],
      'argument' => ['id' => $handler],
    ];
  }

  /**
   * Gets the title of a column of a stats table.
   *
   * @param string $name
   *   The column name.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup|string
   *   The title, the column name for an unknown column.
   */
  private function columnTitle(string $name): TranslatableMarkup|string {
    return match ($name) {
      'ball' => $this->t('Ball'),
      'count' => $this->t('Count'),
      'percentage' => $this->t('Percentage'),
      'last' => $this->t('Last'),
      'best_day' => $this->t('Best day'),
      'frequency' => $this->t('Frequency'),
      'best_friend' => $this->t('Best friend(s)'),
      'worst_friend' => $this->t('Worst friend(s)'),
      default => $name,
    };
  }

  /**
   * Builds the views data of the fields computed by the jpf_views plugins.
   *
   * @return array<string, mixed>
   *   The views data of the fields, keyed by field name.
   */
  private function computedFieldsData(): array {
    return [
      'custom_last_date' => [
        'title' => $this->t('Custom last date'),
        'field' => [
          'title' => $this->t('Custom last date'),
          'help' => $this->t('Translatable custom last date.'),
          'id' => 'custom_last_date',
        ],
      ],
      'custom_best_day' => [
        'title' => $this->t('Custom best day'),
        'field' => [
          'title' => $this->t('Custom best day'),
          'help' => $this->t('Translatable custom best day.'),
          'id' => 'custom_best_day',
        ],
      ],
      'delta' => [
        'title' => $this->t('Delta'),
        'field' => [
          'title' => $this->t('Delta'),
          'help' => $this->t('Delta between last and frequency.'),
          'id' => 'delta',
        ],
      ],
    ];
  }

}
