<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\Database\SchemaDefinition\Column;
use Drupal\Core\Database\SchemaDefinition\ColumnType;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Services\Schema;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(Schema::class)]
#[Group('Custom')]
#[TestDox('Store: Schema service unit')]
final class SchemaTest extends UnitTestCase {

  private Schema $schema;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->schema = new Schema();
  }

  #[Test]
  #[TestDox('idColumn() is a serial id column')]
  public function idColumnIsSerial(): void {
    $column = $this->schema->idColumn();

    $this->assertSame('id', $column->name);
    $this->assertSame(ColumnType::Serial, $column->type);
  }

  #[Test]
  #[TestDox('versionColumn() is a not null char(2) version column')]
  public function versionColumnIsNotNullChar(): void {
    $column = $this->schema->versionColumn();

    $this->assertSame('version', $column->name);
    $this->assertSame(ColumnType::Char, $column->type);
    $this->assertTrue($column->notNull);
    $this->assertSame(2, $column->length);
  }

  #[Test]
  #[TestDox('ballColumns() has one unsigned int column per column name, the last ball sharing it wins')]
  public function ballColumnsAreUniquePerColumnName(): void {
    $columns = $this->schema->ballColumns();
    $expected = array_unique(array_map(static fn (Balls $ball): string => $ball->columnName(), Balls::cases()));

    $this->assertSame(array_values($expected), $this->names($columns));

    foreach ($columns as $column) {
      $this->assertSame(ColumnType::Int, $column->type);
      $this->assertTrue($column->unsigned);
    }

    $lucky = array_find($columns, static fn (Column $column): bool => $column->name === Balls::Lucky->columnName());
    $this->assertSame(Balls::Lucky->value, $lucky?->description);
  }

  #[Test]
  #[TestDox('lottoDrawsColumns() contains id, version, year, month, day, which_draw, day_of_week, then the balls')]
  public function lottoDrawsColumnsContainsExpectedColumns(): void {
    $this->assertSame(
      [
        'id',
        'version',
        'year',
        'month',
        'day',
        'which_draw',
        'day_of_week',
        ...$this->names($this->schema->ballColumns()),
      ],
      $this->names($this->schema->lottoDrawsColumns()),
    );
  }

  #[Test]
  #[TestDox('lottoStatsColumns() contains ball, count, percentage, last, best_day, frequency')]
  public function lottoStatsColumnsContainsExpectedColumns(): void {
    $this->assertSame(
      ['ball', 'count', 'percentage', 'last', 'best_day', 'frequency'],
      $this->names($this->schema->lottoStatsColumns()),
    );
  }

  #[Test]
  #[TestDox('friendsColumns() contains best_friend and worst_friend')]
  public function friendsColumnsContainsExpectedColumns(): void {
    $this->assertSame(['best_friend', 'worst_friend'], $this->names($this->schema->friendsColumns()));
  }

  #[Test]
  #[TestDox('statsTableColumns() adds the friends columns to the balls stats table only')]
  public function statsTableColumnsAddsFriendsToBallsOnly(): void {
    $this->assertSame(
      ['ball', 'count', 'percentage', 'last', 'best_day', 'frequency', 'best_friend', 'worst_friend'],
      $this->names($this->schema->statsTableColumns(Schema::LOTTO_STATS_BALLS_TABLE)),
    );
    $this->assertSame(
      $this->names($this->schema->lottoStatsColumns()),
      $this->names($this->schema->statsTableColumns(Schema::LOTTO_STATS_LUCKY_TABLE)),
    );
  }

  #[Test]
  #[TestDox('versionStatsColumns() contains version and draws_count')]
  public function versionStatsColumnsContainsExpectedColumns(): void {
    $this->assertSame(['version', 'draws_count'], $this->names($this->schema->versionStatsColumns()));
  }

  /**
   * Gets the names of the columns.
   *
   * @param list<\Drupal\Core\Database\SchemaDefinition\Column> $columns
   *   The columns.
   *
   * @return list<string>
   *   The names.
   */
  private function names(array $columns): array {
    return array_map(static fn (Column $column): string => $column->name, $columns);
  }

}
