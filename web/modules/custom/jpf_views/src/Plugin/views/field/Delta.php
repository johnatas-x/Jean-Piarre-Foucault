<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Plugin\views\field;

use Drupal\Component\Datetime\DateTimePlus;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ResultRow;

/**
 * Plugin for delta.
 */
#[ViewsField('delta')]
class Delta extends CustomFieldBase {

  /**
   * {@inheritdoc}
   */
  protected const array QUERY_DB_FIELDS = [
    'frequency',
    'last',
  ];

  /**
   * Delta depends on current day.
   */
  private const int MAX_AGE = 86_400;

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string {
    $current_values = $this->getCurrentValues($values);

    if (!is_string($current_values['last']) || !is_numeric($current_values['frequency'])) {
      return '';
    }

    // Both dates at midnight in the same timezone to avoid DST shifts.
    $last = DateTimePlus::createFromFormat('Y/m/d', $current_values['last'])->setTime(0, 0);
    $today = new DateTimePlus('today');

    $diff = $last->diff($today)->days;

    return (string) ((int) $diff - (int) $current_values['frequency']);
  }

  /**
   * {@inheritdoc}
   */
  public function clickSort($order): void {
    if (!$this->query instanceof Sql) {
      return;
    }

    $this->ensureMyTable();
    $formula = sprintf(
      "DATEDIFF(CURDATE(), STR_TO_DATE(%1\$s.last, '%%Y/%%m/%%d')) - CAST(%1\$s.frequency AS SIGNED)",
      $this->tableAlias,
    );
    $this->query->addOrderBy(NULL, $formula, $order, $this->tableAlias . '_delta_sort');
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return self::MAX_AGE;
  }

}
