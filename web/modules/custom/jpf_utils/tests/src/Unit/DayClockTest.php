<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\jpf_utils\Services\DayClock;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(DayClock::class)]
#[Group('Custom')]
#[TestDox('Utils: DayClock service unit')]
final class DayClockTest extends UnitTestCase {

  /**
   * Timezone before the test.
   */
  private string $defaultTimezone;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Request timezone with DST, as in production.
    $this->defaultTimezone = date_default_timezone_get();
    date_default_timezone_set('Europe/Paris');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    date_default_timezone_set($this->defaultTimezone);

    parent::tearDown();
  }

  /**
   * Builds the clock at the given request time.
   *
   * @param string $request_time
   *   The request time (Europe/Paris).
   *
   * @return \Drupal\jpf_utils\Services\DayClock
   *   The clock.
   */
  private function clock(string $request_time): DayClock {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(new \DateTimeImmutable($request_time)->getTimestamp());

    return new DayClock($time);
  }

  /**
   * Request times and the seconds until the next midnight.
   *
   * @return array<string, array{string, int}>
   *   The request time and the expected seconds.
   */
  public static function secondsProvider(): array {
    return [
      'evening' => ['2026-12-23 23:00:00', 3_600],
      'just after midnight' => ['2026-12-23 00:00:01', 86_399],
      'last second' => ['2026-12-23 23:59:59', 1],
      'DST start (23 hours)' => ['2026-03-29 00:00:00', 82_800],
      'DST end (25 hours)' => ['2026-10-25 00:00:00', 90_000],
    ];
  }

  #[Test]
  #[TestDox('today() returns midnight of the request day, in the request timezone')]
  public function todayReturnsMidnightOfRequestDay(): void {
    $today = $this->clock('2026-12-23 18:42:10')->today();

    $this->assertSame('2026-12-23 00:00:00', $today->format('Y-m-d H:i:s'));
    $this->assertSame('Europe/Paris', $today->getTimezone()->getName());
  }

  #[Test]
  #[TestDox('secondsUntilTomorrow() returns the seconds until the next midnight')]
  #[DataProvider('secondsProvider')]
  public function secondsUntilTomorrowReturnsSecondsUntilMidnight(string $request_time, int $expected): void {
    $this->assertSame($expected, $this->clock($request_time)->secondsUntilTomorrow());
  }

}
