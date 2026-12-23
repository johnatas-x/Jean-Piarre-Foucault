<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_utils\Services\DayClock;
use Drupal\jpf_views\Plugin\views\field\CustomFieldBase;
use Drupal\jpf_views\Plugin\views\field\CustomLastDate;
use Drupal\jpf_views\Plugin\views\field\Delta;
use Drupal\Tests\UnitTestCase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ResultRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(Delta::class)]
#[CoversClass(CustomFieldBase::class)]
#[Group('Custom')]
#[TestDox('Views: Delta field and CustomFieldBase unit')]
final class DeltaTest extends UnitTestCase {

  use ViewsFieldTestTrait;

  /**
   * Timezone before the test.
   */
  private string $defaultTimezone;

  private Delta $field;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Fixed timezone with DST, as in production.
    $this->defaultTimezone = date_default_timezone_get();
    date_default_timezone_set('Europe/Paris');

    $field = $this->bindToTable(new Delta([], 'delta', [], $this->dayClock(time())));
    $this->assertInstanceOf(Delta::class, $field);
    $this->field = $field;
  }

  /**
   * Builds the current day at the given time.
   *
   * @param int $timestamp
   *   The request time.
   *
   * @return \Drupal\jpf_utils\Services\DayClock
   *   The current day.
   */
  private function dayClock(int $timestamp): DayClock {
    $time = $this->createStub(TimeInterface::class);
    $time->method('getRequestTime')->willReturn($timestamp);

    return new DayClock($time);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    date_default_timezone_set($this->defaultTimezone);

    parent::tearDown();
  }

  /**
   * Gets a past date and its age in calendar days.
   *
   * @param string $modifier
   *   Relative date modifier from today.
   *
   * @return array{string, int}
   *   The date (Y/m/d) and the number of days until today.
   */
  private function pastDate(string $modifier): array {
    $date = new \DateTimeImmutable('today')->modify($modifier);
    // Calendar days, computed in UTC so DST cannot interfere.
    $utc = new \DateTimeZone('UTC');
    $days = (int) new \DateTimeImmutable($date->format('Y-m-d'), $utc)
      ->diff(new \DateTimeImmutable(date('Y-m-d'), $utc))
      ->days;

    return [$date->format('Y/m/d'), $days];
  }

  #[Test]
  #[TestDox('render() returns days since last draw minus frequency')]
  public function renderReturnsDaysSinceLastMinusFrequency(): void {
    [$last, $days] = $this->pastDate('-10 days');

    $this->assertSame(10, $days);
    $this->assertSame('3', $this->field->render($this->buildRow(['frequency' => '7', 'last' => $last])));
  }

  #[Test]
  #[TestDox('render() counts calendar days when a DST change happened since the last draw')]
  public function renderCountsCalendarDaysAcrossDst(): void {
    $transitions = new \DateTimeZone('Europe/Paris')->getTransitions(time() - 400 * 86_400, time());
    $last_transition = end($transitions);
    $this->assertIsArray($last_transition);
    $days_ago = (int) floor((time() - $last_transition['ts']) / 86_400) + 2;
    [$last, $days] = $this->pastDate("-$days_ago days");

    $this->assertSame((string) ($days - 4), $this->field->render($this->buildRow(['frequency' => '4', 'last' => $last])));
  }

  #[Test]
  #[TestDox('render() counts the days until the request day (fixed clock)')]
  public function renderCountsDaysUntilRequestDay(): void {
    $field = $this->bindToTable(new Delta([], 'delta', [], $this->dayClock(strtotime('2026-12-23 23:30:00'))));

    // 2026/12/13 to 2026/12/23: 10 days.
    $this->assertSame('6', $field->render($this->buildRow(['frequency' => '4', 'last' => '2026/12/13'])));
  }

  #[Test]
  #[TestDox('render() returns an empty string when frequency or last date is NULL or invalid')]
  public function renderReturnsEmptyStringWhenValueMissing(): void {
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => NULL, 'last' => '2023/11/04'])));
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => '7', 'last' => NULL])));
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => '7', 'last' => 'not a date'])));
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => '7', 'last' => '2023/13/45'])));
  }

  #[Test]
  #[TestDox('render() reads the values with the aliases of the query')]
  public function renderReadsQueryAliases(): void {
    $query = $this->createStub(Sql::class);
    $query->method('addField')
      ->willReturnCallback(static fn (string $table, string $field): string => "relationship_alias_$field");
    $this->field->query = $query;
    $this->field->query();

    $row = new ResultRow(['relationship_alias_frequency' => '4', 'relationship_alias_last' => '2023/11/04']);

    $this->assertNotSame('', $this->field->render($row));
  }

  #[Test]
  #[TestDox('clickSort() orders by the SQL delta formula')]
  public function clickSortOrdersBySqlFormula(): void {
    $query = $this->createMock(Sql::class);
    $query->expects($this->once())
      ->method('addOrderBy')
      ->with(
        NULL,
        "DATEDIFF(CURDATE(), STR_TO_DATE(lsb.last, '%Y/%m/%d')) - CAST(lsb.frequency AS SIGNED)",
        'DESC',
        'lsb_delta_sort',
      );
    $this->field->query = $query;

    $this->field->clickSort('DESC');
  }

  #[Test]
  #[TestDox('query() adds each stats column once, the first one as field alias')]
  public function queryAddsEachColumnOnce(): void {
    $added = [];
    $query = $this->createMock(Sql::class);
    $query->expects($this->exactly(2))
      ->method('addField')
      ->willReturnCallback(static function (string $table, string $field) use (&$added): string {
        $added[] = [$table, $field];

        return "{$table}_$field";
      });
    $this->field->query = $query;

    $this->field->query();

    $this->assertSame([['lsb', 'frequency'], ['lsb', 'last']], $added);
    $this->assertSame('lsb_frequency', $this->field->field_alias);
  }

  #[Test]
  #[TestDox('Cache metadata: stats tag, timezone context and max-age one day for Delta, permanent for other fields')]
  public function cacheMetadata(): void {
    $last_date = new CustomLastDate([], 'custom_last_date', [], $this->createMock(DateFormatterInterface::class));

    $this->assertSame([SchemaInterface::LOTTO_STATS_CACHE_TAG], $this->field->getCacheTags());
    $this->assertSame(['timezone'], $this->field->getCacheContexts());
    $this->assertSame(86_400, $this->field->getCacheMaxAge());
    $this->assertSame([], $last_date->getCacheContexts());
    $this->assertSame(Cache::PERMANENT, $last_date->getCacheMaxAge());
  }

}
