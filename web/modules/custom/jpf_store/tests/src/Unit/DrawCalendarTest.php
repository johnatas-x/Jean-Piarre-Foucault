<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Services\DrawCalendar;
use Drupal\jpf_utils\Enum\Days;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;

#[CoversClass(DrawCalendar::class)]
#[Group('Custom')]
#[TestDox('Store: DrawCalendar unit')]
final class DrawCalendarTest extends UnitTestCase {

  private DatabaseInterface&Stub $jpfDatabase;
  private DrawCalendar $calendar;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->jpfDatabase = $this->createStub(DatabaseInterface::class);
    $this->calendar = new DrawCalendar($this->jpfDatabase);
  }

  #[Test]
  #[TestDox('lastDrawTimestamp() returns midnight of the last draw date')]
  public function lastDrawTimestampReturnsLastDrawDate(): void {
    $jpf_database = $this->createMock(DatabaseInterface::class);
    $jpf_database->expects($this->once())
      ->method('getLastRecord')
      ->willReturn(['id' => '7706', 'version' => 'v5', 'year' => '2026', 'month' => '12', 'day' => '16']);
    $calendar = new DrawCalendar($jpf_database);

    $this->assertSame(new \DateTime('2026-12-16 00:00:00')->getTimestamp(), $calendar->lastDrawTimestamp());
    // The last record is loaded once.
    $this->assertSame(new \DateTime('2026-12-16 00:00:00')->getTimestamp(), $calendar->lastDrawTimestamp());
  }

  /**
   * Last draws and the expected next draw date.
   *
   * @return array<string, array{string, string, string|null}>
   *   Last draw date, version, expected next draw date.
   */
  public static function nextDrawProvider(): array {
    return [
      'Wednesday to Saturday' => ['2026-12-16', 'v5', '2026-12-19'],
      'Saturday to Monday' => ['2026-12-19', 'v5', '2026-12-21'],
      'Monday to Wednesday, across years' => ['2029-12-31', 'v5', '2030-01-02'],
      'v4, Saturday to Monday' => ['2019-11-02', 'v4', '2019-11-04'],
      'v1, Wednesday to Saturday' => ['2008-10-01', 'v1', '2008-10-04'],
      'unknown version' => ['2026-12-16', 'v9', NULL],
    ];
  }

  /**
   * Tests nextDrawTimestamp().
   *
   * @param string $last
   *   The last draw date (Y-m-d).
   * @param string $version
   *   The last draw version.
   * @param string|null $expected
   *   The expected next draw date (Y-m-d).
   */
  #[Test]
  #[TestDox('nextDrawTimestamp() returns the next draw day of the last draw version')]
  #[DataProvider('nextDrawProvider')]
  public function nextDrawTimestampReturnsNextDrawDay(string $last, string $version, ?string $expected): void {
    [$year, $month, $day] = explode('-', $last);
    $this->jpfDatabase->method('getLastRecord')->willReturn(['version' => $version, 'year' => $year, 'month' => $month, 'day' => $day]);

    $expected_timestamp = $expected === NULL
      ? NULL
      : new \DateTime("$expected 00:00:00")->getTimestamp();
    $this->assertSame($expected_timestamp, $this->calendar->nextDrawTimestamp());
  }

  #[Test]
  #[TestDox('nextDrawTimestamp() returns NULL without last draw')]
  public function nextDrawTimestampReturnsNullWithoutLastDraw(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(NULL);

    $this->assertNull($this->calendar->nextDrawTimestamp());
  }

  /**
   * Last records without a usable date.
   *
   * @return array<string, array{array<string, string|null>|null}>
   *   The records.
   */
  public static function recordsWithoutDateProvider(): array {
    return [
      'no record' => [NULL],
      'missing day' => [['year' => '2026', 'month' => '12']],
      'null month' => [['year' => '2026', 'month' => NULL, 'day' => '16']],
    ];
  }

  /**
   * Tests lastDrawTimestamp() without a usable record.
   *
   * @param array<string, string|null>|null $record
   *   The last record.
   */
  #[Test]
  #[TestDox('lastDrawTimestamp() returns NULL without a usable record')]
  #[DataProvider('recordsWithoutDateProvider')]
  public function lastDrawTimestampReturnsNullWithoutDate(?array $record): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn($record);

    $this->assertNull($this->calendar->lastDrawTimestamp());
  }

  /**
   * Tests nextDrawDay().
   *
   * @param string $last
   *   The last draw date (Y-m-d).
   * @param string $version
   *   The last draw version.
   * @param string|null $expected
   *   The expected next draw date (Y-m-d).
   */
  #[Test]
  #[TestDox('nextDrawDay() returns the week day of the next draw')]
  #[DataProvider('nextDrawProvider')]
  public function nextDrawDayReturnsNextDrawWeekDay(string $last, string $version, ?string $expected): void {
    [$year, $month, $day] = explode('-', $last);
    $this->jpfDatabase->method('getLastRecord')->willReturn(['version' => $version, 'year' => $year, 'month' => $month, 'day' => $day]);

    $expected_day = $expected === NULL
      ? NULL
      : Days::from(new \DateTime($expected)->format('l'));
    $this->assertSame($expected_day, $this->calendar->nextDrawDay());
  }

  #[Test]
  #[TestDox('nextDrawDay() returns NULL without last draw')]
  public function nextDrawDayReturnsNullWithoutLastDraw(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(NULL);

    $this->assertNull($this->calendar->nextDrawDay());
  }

}
