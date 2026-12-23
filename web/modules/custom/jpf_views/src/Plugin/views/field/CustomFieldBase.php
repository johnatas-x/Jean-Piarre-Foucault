<?php

declare(strict_types=1);

namespace Drupal\jpf_views\Plugin\views\field;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ResultRow;

/**
 * Base plugin for custom views fields.
 */
abstract class CustomFieldBase extends FieldPluginBase implements CacheableDependencyInterface {

  /**
   * Field DB name.
   *
   * @var string[]
   */
  protected const array QUERY_DB_FIELDS = [];

  /**
   * DB single field.
   */
  protected readonly string $single;

  /**
   * The CustomFieldBase constructor.
   *
   * @param array<mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   */
  public function __construct(array $configuration, string $plugin_id, mixed $plugin_definition) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);

    [$this->single] = static::QUERY_DB_FIELDS;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    if (!$this->query instanceof Sql) {
      return;
    }

    $this->ensureMyTable();
    $this->aliases[$this->single] = $this->query->addField($this->tableAlias, $this->single);
    $this->field_alias = $this->aliases[$this->single];

    foreach (array_diff(static::QUERY_DB_FIELDS, [$this->single]) as $field) {
      $this->aliases[$field] = $this->query->addField($this->tableAlias, $field);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return [SchemaInterface::LOTTO_STATS_CACHE_TAG];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge(): int {
    return Cache::PERMANENT;
  }

  /**
   * Gets the current field value.
   *
   * @param \Drupal\views\ResultRow $values
   *   The current values.
   * @param string $field
   *   The current field.
   *
   * @return string|null
   *   The current value or null if not a string.
   */
  protected function getCurrentValue(ResultRow $values, string $field): ?string {
    // Alias of the query, the default one (base table) before the query.
    $alias = $this->aliases[$field] ?? $this->table . '_' . $field;
    // @phpstan-ignore-next-line property.dynamicName
    $current_value = $values->{$alias} ?? NULL;

    return is_string($current_value)
      ? $current_value
      : NULL;
  }

  /**
   * Gets the current field values.
   *
   * @param \Drupal\views\ResultRow $values
   *   The current values.
   *
   * @return array<string, string|null>
   *   The current values or null if not a string.
   */
  protected function getCurrentValues(ResultRow $values): array {
    return static::QUERY_DB_FIELDS
      |> (fn (array $fields): array => array_map(
        fn (string $field): ?string => $this->getCurrentValue($values, $field),
        $fields,
      ))
      |> (static fn (array $current_values): array => array_combine(static::QUERY_DB_FIELDS, $current_values));
  }

  /**
   * Gets a date value (Y/m/d, as written by the stats) of the current row.
   *
   * @param string|null $value
   *   The value.
   *
   * @return \DateTimeImmutable|null
   *   The date at midnight (request timezone), NULL if missing or invalid.
   */
  protected static function dateValue(?string $value): ?\DateTimeImmutable {
    $date = $value === NULL
      ? FALSE
      : date_create_immutable_from_format('!Y/m/d', $value);

    // No exception (the row still renders); overflows (2023/13/45) rejected.
    return $date !== FALSE && $date->format('Y/m/d') === $value
      ? $date
      : NULL;
  }

}
