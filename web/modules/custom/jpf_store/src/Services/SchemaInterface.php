<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\SchemaDefinition\Column;

/**
 * Provides an interface for all schema definitions.
 */
interface SchemaInterface {

  /**
   * The name of the table which contains all lotto draws.
   */
  final public const string LOTTO_DRAWS_TABLE = 'lotto_draws';

  /**
   * Alias to use for DB queries.
   */
  final public const string LOTTO_TABLE_ALIAS = 'lotto';

  /**
   * The name of the table which contains all versions information.
   */
  final public const string LOTTO_VERSIONS = 'lotto_versions';

  /**
   * The name of the table which contains all balls lotto stats.
   */
  final public const string LOTTO_STATS_BALLS_TABLE = 'lotto_balls_stats';

  /**
   * The name of the table which contains all lucky balls lotto stats.
   */
  final public const string LOTTO_STATS_LUCKY_TABLE = 'lotto_lucky_stats';

  /**
   * List of stat tables with description.
   */
  final public const array LOTTO_STATS_TABLES = [
    'balls' => self::LOTTO_STATS_BALLS_TABLE,
    'lucky balls' => self::LOTTO_STATS_LUCKY_TABLE,
  ];

  /**
   * Cache tag invalidated when stats tables are refreshed.
   */
  final public const string LOTTO_STATS_CACHE_TAG = 'lotto_stats';

  /**
   * Serial primary identifier column.
   *
   * @return \Drupal\Core\Database\SchemaDefinition\Column
   *   The column.
   */
  public function idColumn(): Column;

  /**
   * Version column.
   *
   * @return \Drupal\Core\Database\SchemaDefinition\Column
   *   The column.
   */
  public function versionColumn(): Column;

  /**
   * Ball columns, one per column name (balls sharing a column are merged).
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function ballColumns(): array;

  /**
   * Lotto draws schema columns.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function lottoDrawsColumns(): array;

  /**
   * Lotto stats schema columns.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function lottoStatsColumns(): array;

  /**
   * Friends schema columns (balls stats only).
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function friendsColumns(): array;

  /**
   * Version stats schema columns.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function versionStatsColumns(): array;

}
