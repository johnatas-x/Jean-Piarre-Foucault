<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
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
   */
  public function __construct(
    #[Autowire(service: DayClock::class)]
    private readonly DayClockInterface $dayClock,
  ) {}

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table_name) {
      $data[$table_name]['custom_last_date'] = [
        'title' => $this->t('Custom last date'),
        'group' => $this->t('Custom Table Views'),
        'field' => [
          'title' => $this->t('Custom last date'),
          'help' => $this->t('Translatable custom last date.'),
          'id' => 'custom_last_date',
        ],
      ];
      $data[$table_name]['custom_best_day'] = [
        'title' => $this->t('Custom best day'),
        'group' => $this->t('Custom Table Views'),
        'field' => [
          'title' => $this->t('Custom best day'),
          'help' => $this->t('Translatable custom best day.'),
          'id' => 'custom_best_day',
        ],
      ];
      $data[$table_name]['delta'] = [
        'title' => $this->t('Delta'),
        'group' => $this->t('Custom Table Views'),
        'field' => [
          'title' => $this->t('Delta'),
          'help' => $this->t('Delta between last and frequency.'),
          'id' => 'delta',
        ],
      ];
    }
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

}
