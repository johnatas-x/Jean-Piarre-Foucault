<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_views\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\jpf_views\Plugin\views\field\CustomFieldBase;
use Drupal\jpf_views\Plugin\views\field\CustomLastDate;
use Drupal\jpf_views\Plugin\views\field\Delta;
use Drupal\Tests\UnitTestCase;
use Drupal\views\Plugin\views\query\Sql;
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

    $field = $this->bindToTable(new Delta([], 'delta', []));
    $this->assertInstanceOf(Delta::class, $field);
    $this->field = $field;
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
  #[TestDox('render() returns an empty string when frequency or last date is NULL')]
  public function renderReturnsEmptyStringWhenValueMissing(): void {
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => NULL, 'last' => '2023/11/04'])));
    $this->assertSame('', $this->field->render($this->buildRow(['frequency' => '7', 'last' => NULL])));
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
  #[TestDox('Cache metadata: stats tag, no context, max-age one day for Delta and permanent for other fields')]
  public function cacheMetadata(): void {
    $last_date = new CustomLastDate([], 'custom_last_date', [], $this->createMock(DateFormatterInterface::class));

    $this->assertSame([SchemaInterface::LOTTO_STATS_CACHE_TAG], $this->field->getCacheTags());
    $this->assertSame([], $this->field->getCacheContexts());
    $this->assertSame(86_400, $this->field->getCacheMaxAge());
    $this->assertSame(Cache::PERMANENT, $last_date->getCacheMaxAge());
  }

}
