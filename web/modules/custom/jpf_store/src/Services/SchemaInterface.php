<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\SchemaDefinition\Column;

/**
 * Interface for the schema definitions of the custom tables.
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
   * Cache tag invalidated when new draws are imported.
   */
  final public const string LOTTO_DRAWS_CACHE_TAG = 'lotto_draws';

  /**
   * Cache tag invalidated when stats tables are refreshed.
   */
  final public const string LOTTO_STATS_CACHE_TAG = 'lotto_stats';

  /**
   * Gets the serial primary identifier column.
   *
   * @return \Drupal\Core\Database\SchemaDefinition\Column
   *   The column.
   */
  public function idColumn(): Column;

  /**
   * Gets the version column.
   *
   * @return \Drupal\Core\Database\SchemaDefinition\Column
   *   The column.
   */
  public function versionColumn(): Column;

  /**
   * Gets the ball columns, one per name (balls sharing a column are merged).
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function ballColumns(): array;

  /**
   * Gets the columns of the draws table.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function lottoDrawsColumns(): array;

  /**
   * Gets the columns of the stats tables.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function lottoStatsColumns(): array;

  /**
   * Gets the friends columns (balls stats only).
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function friendsColumns(): array;

  /**
   * Gets the columns of a stats table (friends columns for balls stats only).
   *
   * @param string $table_name
   *   The stats table, one of self::LOTTO_STATS_TABLES.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function statsTableColumns(string $table_name): array;

  /**
   * Gets the columns of the versions table.
   *
   * @return list<\Drupal\Core\Database\SchemaDefinition\Column>
   *   The columns.
   */
  public function versionStatsColumns(): array;

}
