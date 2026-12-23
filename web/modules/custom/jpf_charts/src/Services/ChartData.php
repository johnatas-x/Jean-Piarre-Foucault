<?php

declare(strict_types=1);

namespace Drupal\jpf_charts\Services;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;

/**
 * Chart data (stats and predictions results).
 */
readonly class ChartData implements ChartDataInterface {

  /**
   * Alias of the prediction table.
   */
  private const string PREDICTION_ALIAS = 'prediction';

  /**
   * Prefix of the predicted balls columns aliases.
   */
  private const string PREDICTED_PREFIX = 'predicted_';

  /**
   * The ChartData constructor.
   *
   * @param \Drupal\Core\Database\Connection $databaseConnection
   *   The database connection.
   */
  public function __construct(
    private Connection $databaseConnection,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function ballDelays(string $table): array {
    // Same reference as the "Delta" column of the stats views (jpf_views).
    $today = new \DateTimeImmutable('today');

    return self::mapRecords(
      $this->statsRows($table, ['ball', 'last', 'frequency']),
      static fn (array $record): ?array => self::ballDelay($record, $today),
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function predictionResults(Versions $version, int $limit): array {
    $query = $this->databaseConnection
      ->select(Prediction::LOTTO_PREDICT_TABLE, self::PREDICTION_ALIAS);
    $query->innerJoin(
      SchemaInterface::LOTTO_DRAWS_TABLE,
      SchemaInterface::LOTTO_TABLE_ALIAS,
      SchemaInterface::LOTTO_TABLE_ALIAS . '.id = ' . self::PREDICTION_ALIAS . '.draw_id',
    );
    $query->fields(SchemaInterface::LOTTO_TABLE_ALIAS, ['year', 'month', 'day', ...self::ballColumns()]);
    $query->addField(self::PREDICTION_ALIAS, 'draw_id');

    foreach (self::ballColumns() as $column) {
      $query->addField(self::PREDICTION_ALIAS, $column, self::PREDICTED_PREFIX . $column);
    }

    $rows = $query->condition(self::PREDICTION_ALIAS . '.version', $version->value)
      ->orderBy(self::PREDICTION_ALIAS . '.draw_id', 'DESC')
      ->range(0, $limit)
      ->execute()
      ?->fetchAll(FetchAs::Associative) ?? [];

    // Oldest first.
    return self::mapRecords(array_reverse($rows), self::predictionResult(...));
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function ballCounts(string $table): array {
    return self::mapRecords(
      $this->statsRows($table, ['ball', 'count']),
      static fn (array $record): array => [
        'ball' => self::integer($record['ball'] ?? NULL),
        'count' => self::integer($record['count'] ?? NULL),
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function drawsNumbers(Versions $version): array {
    return array_column($this->datedDraws($version), 'numbers');
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function datedDraws(Versions $version): array {
    $rows = $this->databaseConnection
      ->select(SchemaInterface::LOTTO_DRAWS_TABLE, SchemaInterface::LOTTO_TABLE_ALIAS)
      ->fields(SchemaInterface::LOTTO_TABLE_ALIAS, ['year', 'month', 'day', ...self::ballColumns()])
      ->condition(SchemaInterface::LOTTO_TABLE_ALIAS . '.version', $version->value)
      ->orderBy(SchemaInterface::LOTTO_TABLE_ALIAS . '.id')
      ->execute()
      ?->fetchAll(FetchAs::Associative) ?? [];
    $drawn_balls = $version->drawnBalls();

    // Complete draws only.
    return self::mapRecords($rows, static function (array $record) use ($drawn_balls): ?array {
      $numbers = self::numbers($record, Balls::classicBallsColumn());

      return (
        count($numbers) === $drawn_balls
          ? [
            'date' => self::drawDate($record),
            'numbers' => $numbers,
            'lucky' => self::integer($record[Balls::Lucky->columnName()] ?? NULL),
          ]
          : NULL
      );
    });
  }

  /**
   * Get the rows of a stats table, ordered by ball.
   *
   * @param string $table
   *   The stats table.
   * @param list<string> $fields
   *   The fields.
   *
   * @return array<mixed>
   *   The rows, empty if not a stats table.
   */
  private function statsRows(string $table, array $fields): array {
    if (!in_array($table, SchemaInterface::LOTTO_STATS_TABLES, TRUE)) {
      return [];
    }

    return (
      $this->databaseConnection
        ->select($table, 'stats')
        ->fields('stats', $fields)
        ->orderBy('ball')
        ->execute()
        ?->fetchAll(FetchAs::Associative) ?? []
    );
  }

  /**
   * Map the records of a query (non array records and NULL values skipped).
   *
   * @param array<mixed> $rows
   *   The rows.
   * @param callable(array<mixed>): (T|null) $mapper
   *   The record mapper.
   *
   * @return list<T>
   *   The values.
   *
   * @template T
   */
  private static function mapRecords(array $rows, callable $mapper): array {
    return array_filter($rows, is_array(...))
      |> (static fn (array $records): array => array_map($mapper, $records))
      |> (static fn (array $values): array => array_filter($values, static fn (mixed $value): bool => $value !== NULL))
      |> array_values(...);
  }

  /**
   * Compute the delay of a ball.
   *
   * @param array<mixed> $record
   *   The stats record (ball, last, frequency).
   * @param \DateTimeImmutable $today
   *   Today (midnight).
   *
   * @return array{ball: int, elapsed: int, frequency: int}|null
   *   The delay, NULL if no valid last date or frequency.
   */
  private static function ballDelay(array $record, \DateTimeImmutable $today): ?array {
    $last = is_string($record['last'] ?? NULL)
      ? date_create_immutable_from_format('!Y/m/d', $record['last'])
      : FALSE;
    $frequency = is_numeric($record['frequency'] ?? NULL)
      ? (int) $record['frequency']
      : 0;

    if ($last === FALSE || $frequency <= 0 || !is_numeric($record['ball'] ?? NULL)) {
      return NULL;
    }

    return [
      'ball' => (int) $record['ball'],
      'elapsed' => (int) $last->diff($today)->days,
      'frequency' => $frequency,
    ];
  }

  /**
   * Compute the result of a prediction.
   *
   * @param array<mixed> $record
   *   The joined record (draw date and balls, predicted balls).
   *
   * @return array{draw_id: int, date: int, matches: int, lucky: bool}
   *   The result.
   */
  private static function predictionResult(array $record): array {
    $drawn = self::numbers($record, Balls::classicBallsColumn());
    $predicted = self::numbers($record, Balls::classicBallsColumn(), self::PREDICTED_PREFIX);
    $lucky_column = Balls::Lucky->columnName();
    $predicted_lucky = $record[self::PREDICTED_PREFIX . $lucky_column] ?? NULL;

    return [
      'draw_id' => self::integer($record['draw_id'] ?? NULL),
      'date' => self::drawDate($record),
      'matches' => count(array_intersect($predicted, $drawn)),
      'lucky' =>
        is_numeric($predicted_lucky)
          && self::integer($predicted_lucky) === self::integer($record[$lucky_column] ?? NULL),
    ];
  }

  /**
   * Get the date of a draw record.
   *
   * @param array<mixed> $record
   *   The record (year, month, day).
   *
   * @return int
   *   The timestamp (midnight, site timezone).
   */
  private static function drawDate(array $record): int {
    return new \DateTimeImmutable('today')->setDate(
      self::integer($record['year'] ?? NULL),
      self::integer($record['month'] ?? NULL),
      self::integer($record['day'] ?? NULL),
    )
      ->getTimestamp();
  }

  /**
   * Get the numbers of a record.
   *
   * @param array<mixed> $record
   *   The record.
   * @param array<string> $columns
   *   The balls columns.
   * @param string $prefix
   *   The columns aliases prefix.
   *
   * @return list<int>
   *   The numbers (NULL columns skipped).
   */
  private static function numbers(array $record, array $columns, string $prefix = ''): array {
    return $columns
      |> (static fn (array $names): array => array_map(
        static fn (string $name): mixed => $record[$prefix . $name] ?? NULL,
        $names,
      ))
      |> (static fn (array $values): array => array_filter($values, is_numeric(...)))
      |> (static fn (array $values): array => array_map(intval(...), $values))
      |> array_values(...);
  }

  /**
   * Get an integer value.
   *
   * @param mixed $value
   *   The value.
   *
   * @return int
   *   The integer, 0 if not numeric.
   */
  private static function integer(mixed $value): int {
    return is_numeric($value)
      ? (int) $value
      : 0;
  }

  /**
   * Get the balls columns (classic balls + lucky/complementary).
   *
   * @return array<string>
   *   The columns.
   */
  private static function ballColumns(): array {
    return [...Balls::classicBallsColumn(), Balls::Lucky->columnName()];
  }

}
