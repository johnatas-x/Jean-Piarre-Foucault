<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Services;

use Drupal\Component\Datetime\DateTimePlus;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\Statement\FetchAs;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Enum\Days;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stats filling methods.
 */
readonly class FillStats implements FillStatsInterface {

  /**
   * Minimum number of outputs to calculate frequency.
   */
  private const int OUT_MIN = 2;

  /**
   * Draw date as a sortable Ymd number.
   */
  private const string DATE_NUMBER_EXPRESSION = 'lotto.year * 10000 + lotto.month * 100 + lotto.day';

  /**
   * From this number of tied friends on, no friend is stored.
   */
  private const int MAX_TIED_FRIENDS = 5;

  /**
   * The FillStats constructor.
   *
   * @param \Drupal\Core\Database\Connection $databaseConnection
   *   The database connection.
   * @param \Drupal\jpf_store\Services\DatabaseInterface $jpfDatabase
   *   The custom database services.
   */
  public function __construct(
    private Connection $databaseConnection,
    #[Autowire(service: Database::class)]
    private DatabaseInterface $jpfDatabase,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function fillBallStats(Versions $version, string $type, int $ball): void {
    $total_count = $this->jpfDatabase->getCountRecords($version);
    $table = $type === 'balls'
      ? SchemaInterface::LOTTO_STATS_BALLS_TABLE
      : SchemaInterface::LOTTO_STATS_LUCKY_TABLE;

    if ($total_count === 0) {
      // No draw: remove outdated stats.
      $this->databaseConnection
        ->delete($table)
        ->condition('ball', $ball)
        ->execute();

      return;
    }

    $count = $this->getCount($table, $ball, $version);

    $fields = [
      'count' => $count,
      'percentage' => ($count / $total_count) * 100,
      'last' => $this->getLast($table, $ball, $version),
      'best_day' => $this->getBestDay($table, $ball, $version),
      'frequency' => $this->getFrequency($table, $ball, $version, $count),
    ];

    if ($type === 'balls') {
      $fields += $this->getFriends($ball, $version);
    }

    $this->databaseConnection
      ->merge($table)
      ->key('ball', $ball)
      ->fields($fields)
      ->execute();
  }

  /**
   * Adds the condition on the current ball to a query.
   *
   * @param string $table
   *   The DB table.
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The current query.
   * @param int $ball
   *   The current ball.
   */
  private function ballCondition(string $table, SelectInterface $query, int $ball): void {
    if ($table === SchemaInterface::LOTTO_STATS_LUCKY_TABLE) {
      $query->condition(Balls::Lucky->columnName(), $ball);

      return;
    }

    $ball_condition = $query->orConditionGroup();

    foreach (Balls::classicBalls() as $classic_ball) {
      $ball_condition->condition($classic_ball->columnName(), $ball);
    }

    $query->condition($ball_condition);
  }

  /**
   * Gets the outings count of the given ball for the given version.
   *
   * @param string $table
   *   The ball table.
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   *
   * @return int
   *   Count of draws.
   */
  private function getCount(string $table, int $ball, Versions $version): int {
    $count_query = $this->baseSelectQuery($table, $ball, $version, ['id']);
    $count = $count_query->countQuery()
      ->execute()
      ?->fetchField();

    return is_numeric($count)
      ? (int) $count
      : 0;
  }

  /**
   * Gets the last draw date of the given ball for the given version.
   *
   * @param string $table
   *   The ball table.
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   *
   * @return string|null
   *   The last draw or null if this ball has never been drawn.
   */
  private function getLast(string $table, int $ball, Versions $version): ?string {
    $last_query = $this->baseSelectQuery($table, $ball, $version, ['year', 'month', 'day']);
    $last_result = $last_query->orderBy('id', 'DESC')
      ->range(0, 1)
      ->execute()
      ?->fetchAssoc();

    if (
      isset($last_result['year'], $last_result['month'], $last_result['day'])
      && is_numeric($last_result['year'])
      && is_numeric($last_result['month'])
      && is_numeric($last_result['day'])
    ) {
      $year = (int) $last_result['year'];
      $month = (int) $last_result['month'];
      $day = (int) $last_result['day'];

      return sprintf('%d/%02d/%02d', $year, $month, $day);
    }

    return NULL;
  }

  /**
   * Gets the day(s) the given ball is drawn the most in the given version.
   *
   * @param string $table
   *   The ball table.
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   *
   * @return string|null
   *   The day name. If multiple, days. If all, null.
   */
  private function getBestDay(string $table, int $ball, Versions $version): ?string {
    $query = $this->baseSelectQuery($table, $ball, $version, ['day_of_week']);
    $query->addExpression('count(day_of_week)', 'count');
    $query->groupBy('lotto.day_of_week');
    $counts = $query->execute()?->fetchAllKeyed();

    if (empty($counts)) {
      return NULL;
    }

    $days = array_keys($counts, max($counts), TRUE)
      |> (static fn (array $values): array => array_map(
        static fn (string $value): ?string => Days::fromMethod('capitalizeFrenchLabel', $value)?->value,
        $values,
      ))
      |> array_filter(...);

    // Tied on every draw day of the version: no best day.
    if (empty($days) || count($days) === $this->getDrawDaysCount($version)) {
      return NULL;
    }

    return implode(self::DAYS_SEPARATOR, $days);
  }

  /**
   * Gets the average days between two outings of the ball in the version.
   *
   * The sum of the gaps between consecutive outings telescopes: only the
   * first and last outings matter.
   *
   * @param string $table
   *   The ball table.
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   * @param int $count
   *   The outings count of the ball.
   *
   * @return int|null
   *   The average number of days, null if less than two outings or invalid
   *   dates.
   */
  private function getFrequency(string $table, int $ball, Versions $version, int $count): ?int {
    if ($count < self::OUT_MIN) {
      return NULL;
    }

    $query = $this->baseSelectQuery($table, $ball, $version, []);
    $query->addExpression('MIN(' . self::DATE_NUMBER_EXPRESSION . ')', 'first');
    $query->addExpression('MAX(' . self::DATE_NUMBER_EXPRESSION . ')', 'last');
    $range = $query->execute()?->fetchAssoc();

    if (!is_array($range) || !is_numeric($range['first'] ?? NULL) || !is_numeric($range['last'] ?? NULL)) {
      return NULL;
    }

    // Midnight UTC (no DST): whole days apart. Invalid dates are reported by
    // hasErrors() (the constructor doesn't throw).
    $first = new DateTimePlus((string) $range['first'], 'UTC');
    $last = new DateTimePlus((string) $range['last'], 'UTC');

    if ($first->hasErrors() || $last->hasErrors()) {
      return NULL;
    }

    return (int) round((int) $first->diff($last)->days / ($count - 1));
  }

  /**
   * Gets the balls drawn the most and the least with the ball in the version.
   *
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   *
   * @return array{best_friend: string|null, worst_friend: string|null}
   *   The ball numbers (comma separated when tied), NULL without draw or with
   *   too many tied balls.
   */
  private function getFriends(int $ball, Versions $version): array {
    $query = $this->baseSelectQuery(SchemaInterface::LOTTO_DRAWS_TABLE, $ball, $version, Balls::classicBallsColumn());
    $rows = $query->execute()?->fetchAll(FetchAs::List) ?? [];

    // Balls never drawn with the current ball count as zero.
    $counts = array_fill_keys(range(Balls::BALL_MIN, Balls::BALL_MAX), 0);
    unset($counts[$ball]);

    $counts = $rows
      |> (static fn (array $draws): array => array_merge(...array_filter($draws, is_array(...))))
      |> (static fn (array $values): array => array_filter(
        $values,
        static fn (mixed $val): bool => is_string($val) && $val !== '' && $val !== (string) $ball,
      ))
      |> array_count_values(...)
      |> (static fn (array $drawn): array => array_replace($counts, $drawn));

    // No draw with the current ball: no friend.
    if ($rows === [] || $counts === []) {
      return ['best_friend' => NULL, 'worst_friend' => NULL];
    }

    return [
      'best_friend' => $this->tiedFriends($counts, max($counts)),
      'worst_friend' => $this->tiedFriends($counts, min($counts)),
    ];
  }

  /**
   * Formats the friends drawn the given number of times with the current ball.
   *
   * @param array<int|string, int> $counts
   *   The draws count with the current ball, keyed by ball number.
   * @param int $count
   *   The number of draws of the friends.
   *
   * @return string|null
   *   The sorted ball numbers, comma separated, NULL with too many tied balls.
   */
  private function tiedFriends(array $counts, int $count): ?string {
    $friends = array_keys($counts, $count, TRUE);

    if (count($friends) >= self::MAX_TIED_FRIENDS) {
      return NULL;
    }

    sort($friends);

    return implode(', ', $friends);
  }

  /**
   * Gets the number of distinct draw days of the given version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   *
   * @return int
   *   The number of draw days.
   */
  private function getDrawDaysCount(Versions $version): int {
    $query = $this->jpfDatabase
      ->selectLotto()
      ->condition('version', $version->value);
    $query->addExpression('COUNT(DISTINCT day_of_week)', 'days_count');
    $count = $query->execute()?->fetchField();

    return is_numeric($count)
      ? (int) $count
      : 0;
  }

  /**
   * Builds the base of all the select queries.
   *
   * @param string $table
   *   The ball table.
   * @param int $ball
   *   The current ball.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The current version.
   * @param array<string> $fields
   *   Fields to select (none: expressions only, not all fields).
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The initialized query.
   */
  private function baseSelectQuery(string $table, int $ball, Versions $version, array $fields): SelectInterface {
    $query = $this->jpfDatabase
      ->selectLotto()
      ->condition('version', $version->value);

    if ($fields !== []) {
      $query->fields(SchemaInterface::LOTTO_TABLE_ALIAS, $fields);
    }

    $this->ballCondition($table, $query, $ball);

    return $query;
  }

}
