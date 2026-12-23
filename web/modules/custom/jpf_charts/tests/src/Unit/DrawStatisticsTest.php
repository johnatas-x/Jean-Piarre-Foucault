<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Services\DrawStatistics;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(DrawStatistics::class)]
#[Group('Custom')]
#[TestDox('Charts: DrawStatistics unit')]
final class DrawStatisticsTest extends UnitTestCase {

  /**
   * Draws of the tests.
   */
  private const array DRAWS = [
    [1, 2, 3, 4, 5],
    [2, 4, 6, 8, 10],
    [25, 30, 35, 40, 49],
  ];

  #[Test]
  #[TestDox('sumClasses() counts the draws by sum class, empty classes in between included')]
  public function sumClasses(): void {
    $classes = new DrawStatistics()->sumClasses(self::DRAWS, 10);

    // Sums 15, 30 and 179.
    $this->assertSame(range(10, 170, 10), array_keys($classes));
    $this->assertSame(1, $classes[10]);
    $this->assertSame(0, $classes[20]);
    $this->assertSame(1, $classes[30]);
    $this->assertSame(1, $classes[170]);
    $this->assertSame(3, array_sum($classes));
    $this->assertSame([], new DrawStatistics()->sumClasses([], 10));
  }

  #[Test]
  #[TestDox('matchingCounts() counts the draws by number of numbers matching a condition')]
  public function matchingCounts(): void {
    $even = new DrawStatistics()->matchingCounts(self::DRAWS, 5, static fn (int $number): bool => $number % 2 === 0);

    $this->assertSame([0, 0, 2, 0, 0, 1], $even);
  }

  #[Test]
  #[TestDox('repeatCounts() counts the numbers of the previous draw drawn again, first draw excluded')]
  public function repeatCounts(): void {
    $statistics = new DrawStatistics();

    $this->assertSame([1, 0, 1, 0, 0, 0], $statistics->repeatCounts(self::DRAWS, 5));
    $this->assertSame([0, 0, 0, 0, 0, 0], $statistics->repeatCounts([[1, 2, 3, 4, 5]], 5));
  }

  #[Test]
  #[TestDox('lastDigitCounts() counts the outings by last digit (4 numbers of 1-49 end with 0)')]
  public function lastDigitCounts(): void {
    $statistics = new DrawStatistics();

    $this->assertSame([3, 1, 2, 1, 2, 3, 1, 0, 1, 1], $statistics->lastDigitCounts(array_merge(...self::DRAWS)));
    $this->assertSame([4, 5, 5, 5, 5, 5, 5, 5, 5, 5], $statistics->lastDigitCounts(range(1, 49)));
  }

  #[Test]
  #[TestDox('rollingOutings() counts the outings of each number over a rolling window, last draw always sampled')]
  public function rollingOutings(): void {
    $draws = [[1, 2], [1, 3], [2, 3], [1, 2], [3, 4]];

    $rolling = new DrawStatistics()->rollingOutings($draws, 2, 2, 4);

    // Windows ending at draws 1, 3 and 4 (last).
    $this->assertSame([1, 3, 4], $rolling['samples']);
    $this->assertSame([1, 2, 3, 4], array_keys($rolling['outings']));
    $this->assertSame([2, 1, 1], $rolling['outings'][1]);
    $this->assertSame([1, 2, 1], $rolling['outings'][2]);
    $this->assertSame([1, 1, 1], $rolling['outings'][3]);
    $this->assertSame([0, 0, 1], $rolling['outings'][4]);
  }

}
