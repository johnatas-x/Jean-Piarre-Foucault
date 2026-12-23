<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Plugin\views\field;

use Drupal\jpf_utils\Services\DayClock;
use Drupal\jpf_utils\Services\DayClockInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Views field of the delta: days since the last outing minus the average gap.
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
   *
   * Upper bound saved in the cache metadata of the views: the stats views
   * expire at midnight (JpfViewsHooks::viewsPreRender()).
   */
  private const int MAX_AGE = 86_400;

  /**
   * The Delta constructor.
   *
   * @param array<mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\jpf_utils\Services\DayClockInterface $dayClock
   *   The current day.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected readonly DayClockInterface $dayClock,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values): string {
    $current_values = $this->getCurrentValues($values);
    // Midnight, as today: whole calendar days, even across a DST change.
    $last = self::dateValue($current_values['last']);

    if ($last === NULL || !is_numeric($current_values['frequency'])) {
      return '';
    }

    $diff = $last->diff($this->dayClock->today())->days;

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
    $alias = $this->tableAlias;
    // The delta of render() in SQL: the day of the DB server shifts every row
    // alike (same order).
    $formula = "DATEDIFF(CURDATE(), STR_TO_DATE($alias.last, '%Y/%m/%d')) - CAST($alias.frequency AS SIGNED)";
    $this->query->addOrderBy(NULL, $formula, $order, $alias . '_delta_sort');
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return [DayClockInterface::CACHE_CONTEXT];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return self::MAX_AGE;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $configuration
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(DayClock::class),
    );
  }

}
