<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Unit;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\Delete;
use Drupal\Core\Database\Query\Merge;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\StatementInterface;
use Drupal\jpf_stats\Services\FillStats;
use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

#[CoversClass(FillStats::class)]
#[Group('Custom')]
#[TestDox('Stats: FillStats unit')]
final class FillStatsTest extends UnitTestCase {

  /**
   * Tested ball.
   */
  private const int BALL = 5;

  /**
   * Total draws count of the version.
   */
  private const int TOTAL_COUNT = 200;

  /**
   * First/last outings of the tested ball: 343 days, i.e. 7 days between
   * two of its 50 outings.
   */
  private const array RANGE = ['first' => '20230101', 'last' => '20231210'];

  private Connection&MockObject $databaseConnection;
  private DatabaseInterface&Stub $jpfDatabase;
  private FillStats $service;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->databaseConnection = $this->createMock(Connection::class);
    $this->jpfDatabase = $this->createStub(DatabaseInterface::class);
    $this->jpfDatabase->method('getCountRecords')->willReturn(self::TOTAL_COUNT);

    $this->service = new FillStats($this->databaseConnection, $this->jpfDatabase);
  }

  /**
   * Builds a fluent select query whose statement returns the given result.
   *
   * @param string $fetch_method
   *   The statement fetch method (fetchField, fetchAssoc...).
   * @param mixed $result
   *   The value returned by the fetch method.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The select stub.
   */
  private function buildSelectStub(string $fetch_method, mixed $result): SelectInterface {
    $statement = $this->createStub(StatementInterface::class);
    $statement->method($fetch_method)->willReturn($result);

    $condition = $this->createStub(ConditionInterface::class);
    $condition->method('condition')->willReturnSelf();

    $select = $this->createStub(SelectInterface::class);

    foreach (['fields', 'condition', 'orderBy', 'range', 'groupBy'] as $method) {
      $select->method($method)->willReturnSelf();
    }

    $select->method('orConditionGroup')->willReturn($condition);
    $select->method('addExpression')->willReturn('alias');
    $select->method('countQuery')->willReturn($select);
    $select->method('execute')->willReturn($statement);

    return $select;
  }

  /**
   * Stubs the successive selectLotto() queries run by fillBallStats().
   *
   * Order: count, last, best day counts, draw days count, frequency range
   * (only from two outings), friend rows (best and worst friends).
   *
   * @param array<string, int> $day_counts
   *   Draws count per French day label.
   * @param int $draw_days
   *   Distinct draw days count of the version.
   * @param array{first: string, last: string}|false|null $range
   *   First/last outings (Ymd) fetched by the frequency query, NULL for a
   *   single outing (no frequency query).
   * @param list<list<string|null>> $friend_rows
   *   Balls columns of the draws containing the tested ball.
   */
  private function stubQueries(array $day_counts, int $draw_days, array|false|null $range, array $friend_rows): void {
    $count = $range === NULL
      ? '1'
      : '50';
    $frequency_stub = $range === NULL
      ? []
      : [$this->buildSelectStub('fetchAssoc', $range)];

    $this->jpfDatabase->method('selectLotto')->willReturnOnConsecutiveCalls(...[
      $this->buildSelectStub('fetchField', $count),
      $this->buildSelectStub('fetchAssoc', ['year' => '2023', 'month' => '12', 'day' => '9']),
      $this->buildSelectStub('fetchAllKeyed', $day_counts),
      $this->buildSelectStub('fetchField', (string) $draw_days),
      ...$frequency_stub,
      $this->buildSelectStub('fetchAll', $friend_rows),
    ]);
  }

  /**
   * Expects a single merge into the given table and captures merged fields.
   *
   * @param string $table
   *   The expected stats table.
   *
   * @return \ArrayObject<string, mixed>
   *   The merged fields, filled when merge is executed.
   */
  private function expectMerge(string $table): \ArrayObject {
    $fields = new \ArrayObject();

    $merge = $this->createMock(Merge::class);
    $merge->expects($this->once())->method('key')->with('ball', self::BALL)->willReturnSelf();
    $merge->expects($this->once())
      ->method('fields')
      ->willReturnCallback(static function (array $values) use ($fields, $merge): Merge {
        $fields->exchangeArray($values);

        return $merge;
      });
    $merge->expects($this->once())->method('execute');

    $this->databaseConnection->expects($this->once())
      ->method('merge')
      ->with($table)
      ->willReturn($merge);

    return $fields;
  }

  #[Test]
  #[TestDox('fillBallStats() deletes the ball stats row without merging when total count is zero')]
  public function fillBallStatsDeletesRowWhenTotalCountIsZero(): void {
    $jpf_database = $this->createMock(DatabaseInterface::class);
    $jpf_database->method('getCountRecords')->willReturn(0);
    $jpf_database->expects($this->never())->method('selectLotto');

    $delete = $this->createMock(Delete::class);
    $delete->expects($this->once())->method('condition')->with('ball', self::BALL)->willReturnSelf();
    $delete->expects($this->once())->method('execute');

    $this->databaseConnection->expects($this->once())
      ->method('delete')
      ->with(SchemaInterface::LOTTO_STATS_LUCKY_TABLE)
      ->willReturn($delete);
    $this->databaseConnection->expects($this->never())->method('merge');

    new FillStats($this->databaseConnection, $jpf_database)->fillBallStats(Versions::Fifth, 'lucky balls', self::BALL);
  }

  #[Test]
  #[TestDox('fillBallStats() stores a percentage of 100 when the ball is in every draw')]
  public function fillBallStatsStoresFullPercentage(): void {
    $jpf_database = $this->createStub(DatabaseInterface::class);
    $jpf_database->method('getCountRecords')->willReturn(50);
    $jpf_database->method('selectLotto')->willReturnOnConsecutiveCalls(
      $this->buildSelectStub('fetchField', '50'),
      $this->buildSelectStub('fetchAssoc', ['year' => '2023', 'month' => '12', 'day' => '9']),
      $this->buildSelectStub('fetchAllKeyed', ['Samedi' => 50]),
      $this->buildSelectStub('fetchField', '3'),
      $this->buildSelectStub('fetchAssoc', self::RANGE),
    );
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_LUCKY_TABLE);

    new FillStats($this->databaseConnection, $jpf_database)->fillBallStats(Versions::Fifth, 'lucky balls', self::BALL);

    // An exact division gives an integer.
    $this->assertEquals(100, $fields['percentage']);
  }

  #[Test]
  #[TestDox('fillBallStats() for lucky balls merges stats without friends into the lucky stats table')]
  public function fillBallStatsForLuckyBallsMergesWithoutFriends(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, self::RANGE, []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_LUCKY_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'lucky balls', self::BALL);

    $this->assertSame(['count', 'percentage', 'last', 'best_day', 'frequency'], array_keys($fields->getArrayCopy()));
  }

  #[Test]
  #[TestDox('fillBallStats() for balls computes count, percentage, last, best_day, frequency and friends')]
  public function fillBallStatsForBallsComputesAllStatsFields(): void {
    $others = array_values(array_diff(Balls::classicNumbers(), [self::BALL]));
    // Each other ball drawn once with the tested ball, all but 48 and 49
    // twice, and 1, 2, 3 three times.
    $rows = [
      ...array_chunk(array_map('strval', $others), 4),
      ...array_chunk(array_map('strval', array_diff($others, [48, 49])), 5),
      ['1', '2', '3', (string) self::BALL, NULL, NULL],
    ];
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, self::RANGE, $rows);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertSame([
      'count' => 50,
      'percentage' => 25.0,
      'last' => '2023/12/09',
      'best_day' => 'Saturday',
      'frequency' => 7,
      'best_friend' => '1, 2, 3',
      'worst_friend' => '48, 49',
    ], $fields->getArrayCopy());
  }

  #[Test]
  #[TestDox('fillBallStats() joins tied best days with the days separator')]
  public function fillBallStatsJoinsTiedBestDays(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 3, 'Mercredi' => 1], 3, self::RANGE, []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertSame('Saturday' . FillStatsInterface::DAYS_SEPARATOR . 'Monday', $fields['best_day']);
  }

  #[Test]
  #[TestDox('fillBallStats() sets best_day to null when all draw days of the version are tied')]
  public function fillBallStatsBestDayNullWhenAllDrawDaysTied(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 3, 'Mercredi' => 3], 3, self::RANGE, []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertNull($fields['best_day']);
  }

  #[Test]
  #[TestDox('fillBallStats() sets frequency to null when fewer than two outings')]
  public function fillBallStatsFrequencyNullWhenFewerThanTwoOutings(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, NULL, []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertNull($fields['frequency']);
  }

  #[Test]
  #[TestDox('fillBallStats() sets frequency to null when an outing date is invalid')]
  public function fillBallStatsFrequencyNullWhenInvalidDate(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, ['first' => '20231399', 'last' => '20231210'], []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertNull($fields['frequency']);
  }

  #[Test]
  #[TestDox('fillBallStats() sets frequency to null when the outings range is not fetched')]
  public function fillBallStatsFrequencyNullWhenRangeMissing(): void {
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, FALSE, []);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertNull($fields['frequency']);
  }

  #[Test]
  #[TestDox('fillBallStats() sets friends to null when no draw or too many tied friends')]
  public function fillBallStatsFriendsNullWhenNoDrawOrTooManyTied(): void {
    // 5 best friends tied, and 43 never drawn balls tied as worst friends.
    $this->stubQueries(['Samedi' => 3, 'Lundi' => 2], 3, self::RANGE, [['7', '12', '23', '34', '45', (string) self::BALL]]);
    $fields = $this->expectMerge(SchemaInterface::LOTTO_STATS_BALLS_TABLE);

    $this->service->fillBallStats(Versions::Fifth, 'balls', self::BALL);

    $this->assertNull($fields['best_friend']);
    $this->assertNull($fields['worst_friend']);
  }

}
