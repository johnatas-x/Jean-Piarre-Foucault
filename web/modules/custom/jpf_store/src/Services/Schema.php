<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\SchemaDefinition\Column;
use Drupal\jpf_store\Enum\Balls;

/**
 * Schema definitions for custom store tables.
 */
readonly class Schema implements SchemaInterface {

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function idColumn(): Column {
    return Column::serial(name: 'id', description: 'The primary identifier.');
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function versionColumn(): Column {
    return Column::char(name: 'version', description: 'Version', notNull: TRUE, length: 2);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function ballColumns(): array {
    $columns = [];

    foreach (Balls::cases() as $ball) {
      $column_name = $ball->columnName();
      $columns[$column_name] = Column::int(name: $column_name, description: $ball->value, unsigned: TRUE);
    }

    return array_values($columns);
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lottoDrawsColumns(): array {
    return [
      $this->idColumn(),
      $this->versionColumn(),
      Column::int(name: 'year', description: 'Year', notNull: TRUE, unsigned: TRUE),
      Column::int(name: 'month', description: 'Month', notNull: TRUE, unsigned: TRUE),
      Column::int(name: 'day', description: 'Day', notNull: TRUE, unsigned: TRUE),
      Column::int(name: 'which_draw', description: 'First or second draw', notNull: TRUE, unsigned: TRUE),
      Column::char(name: 'day_of_week', description: 'Day of week', notNull: TRUE, length: 8),
      ...$this->ballColumns(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function lottoStatsColumns(): array {
    return [
      Column::int(name: 'ball', description: 'Ball', notNull: TRUE, unsigned: TRUE),
      Column::int(name: 'count', description: 'Count', notNull: TRUE, unsigned: TRUE),
      Column::numeric(
        name: 'percentage',
        description: 'Percentage',
        notNull: FALSE,
        unsigned: TRUE,
        // Up to 100 % (a ball in every draw, e.g. the first draw of a version).
        precision: 7,
        scale: 4,
      ),
      Column::char(name: 'last', description: 'Last', notNull: FALSE, length: 10),
      Column::char(
        name: 'best_day',
        description: 'Day on which this ball is released the most',
        notNull: FALSE,
        length: 64,
      ),
      Column::int(
        name: 'frequency',
        description: 'Average number of days between two outings',
        notNull: FALSE,
        unsigned: TRUE,
      ),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function friendsColumns(): array {
    $columns = [];

    foreach (['best' => 'most', 'worst' => 'least'] as $column => $wording) {
      $columns[] = Column::char(
        name: "{$column}_friend",
        description: "Ball(s) that comes out $wording often with the current ball",
        notNull: FALSE,
        length: 32,
      );
    }

    return $columns;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function statsTableColumns(string $table_name): array {
    if ($table_name !== self::LOTTO_STATS_BALLS_TABLE) {
      return $this->lottoStatsColumns();
    }

    return [...$this->lottoStatsColumns(), ...$this->friendsColumns()];
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function versionStatsColumns(): array {
    return [
      $this->versionColumn(),
      Column::int(name: 'draws_count', description: 'Draws count', notNull: FALSE, unsigned: TRUE),
    ];
  }

}
