<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Services\Probabilities;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(Probabilities::class)]
#[Group('Custom')]
#[TestDox('Charts: Probabilities unit')]
final class ProbabilitiesTest extends UnitTestCase {

  #[Test]
  #[TestDox('sumProbabilities() gives the exact distribution of the sum (small case counted by hand)')]
  public function sumProbabilitiesSmallCase(): void {
    // 2 numbers among 1-4: 1+2, 1+3, 1+4, 2+3, 2+4, 3+4.
    $this->assertEqualsWithDelta(
      [3 => 1 / 6, 4 => 1 / 6, 5 => 2 / 6, 6 => 1 / 6, 7 => 1 / 6],
      new Probabilities()->sumProbabilities(2, 4),
      1e-12,
    );
  }

  #[Test]
  #[TestDox('sumProbabilities() of 5 numbers among 49: sums 15 to 235, mean 125, total 1')]
  public function sumProbabilitiesLotto(): void {
    $probabilities = new Probabilities()->sumProbabilities(5, 49);
    $mean = array_sum(array_map(static fn (int $sum, float $probability): float => $sum * $probability, array_keys($probabilities), $probabilities));

    $this->assertSame(15, array_key_first($probabilities));
    $this->assertSame(235, array_key_last($probabilities));
    $this->assertEqualsWithDelta(1.0, array_sum($probabilities), 1e-9);
    $this->assertEqualsWithDelta(125.0, $mean, 1e-9);
  }

  #[Test]
  #[TestDox('hypergeometric() gives the chance of drawing 0 to N numbers of a subset')]
  public function hypergeometric(): void {
    $probabilities = new Probabilities()->hypergeometric(5, 5, 49);

    $this->assertCount(6, $probabilities);
    $this->assertEqualsWithDelta(1.0, array_sum($probabilities), 1e-9);
    // Jackpot: 1 chance out of C(49, 5).
    $this->assertEqualsWithDelta(1 / 1_906_884, $probabilities[5], 1e-15);
    $this->assertEqualsWithDelta([0.5, 0.5], new Probabilities()->hypergeometric(1, 1, 2), 1e-12);
  }

  #[Test]
  #[TestDox('Out of range parameters give no probabilities')]
  public function outOfRange(): void {
    $probabilities = new Probabilities();

    $this->assertSame([], $probabilities->sumProbabilities(0, 49));
    $this->assertSame([], $probabilities->sumProbabilities(50, 49));
    $this->assertSame([], $probabilities->hypergeometric(5, 50, 49));
    $this->assertSame([], $probabilities->hypergeometric(-1, 5, 49));
  }

}
