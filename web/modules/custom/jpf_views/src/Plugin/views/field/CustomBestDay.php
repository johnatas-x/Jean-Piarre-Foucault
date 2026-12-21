<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Plugin\views\field;

use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_utils\Enum\Days;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\ResultRow;

/**
 * Plugin for translatable custom best day.
 */
#[ViewsField('custom_best_day')]
class CustomBestDay extends CustomFieldBase {

  /**
   * {@inheritdoc}
   */
  protected const array QUERY_DB_FIELDS = ['best_day'];

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string {
    $current_value = $this->getCurrentValue($values, $this->single);

    if (!is_string($current_value)) {
      return '';
    }

    return explode(FillStatsInterface::DAYS_SEPARATOR, $current_value)
      |> (static fn (array $days): array => array_map(
        static fn (string $day): string => Days::tryFrom($day)?->label()->render() ?? $day,
        $days,
      ))
      |> (fn (array $days): string => implode(' ' . $this->t('or')->render() . ' ', $days));
  }

}
