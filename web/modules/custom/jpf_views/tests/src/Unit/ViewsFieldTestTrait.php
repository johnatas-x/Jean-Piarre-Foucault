<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_views\Plugin\views\field\CustomFieldBase;
use Drupal\views\ResultRow;

/**
 * Helpers for custom views field plugins unit tests.
 *
 * Must be used in a \Drupal\Tests\UnitTestCase subclass.
 */
trait ViewsFieldTestTrait {

  /**
   * The views table alias.
   */
  protected static string $tableAlias = 'lsb';

  /**
   * Sets a container with the string translation stub.
   */
  protected function setUpTranslationContainer(): void {
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Binds the field to the balls stats table, as views init() would do.
   *
   * @param \Drupal\jpf_views\Plugin\views\field\CustomFieldBase $field
   *   The field plugin.
   *
   * @return \Drupal\jpf_views\Plugin\views\field\CustomFieldBase
   *   The field plugin.
   */
  protected function bindToTable(CustomFieldBase $field): CustomFieldBase {
    $field->table = SchemaInterface::LOTTO_STATS_BALLS_TABLE;
    $field->tableAlias = self::$tableAlias;

    return $field;
  }

  /**
   * Builds a views result row from stats table values.
   *
   * @param array<string, string|null> $values
   *   Values keyed by stats table column.
   *
   * @return \Drupal\views\ResultRow
   *   The row.
   */
  protected function buildRow(array $values): ResultRow {
    $row_values = [];

    foreach ($values as $column => $value) {
      $row_values[SchemaInterface::LOTTO_STATS_BALLS_TABLE . '_' . $column] = $value;
    }

    return new ResultRow($row_values);
  }

}
