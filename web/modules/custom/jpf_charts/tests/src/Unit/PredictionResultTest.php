<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Unit;

use Drupal\jpf_charts\Enum\PredictionResult;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(PredictionResult::class)]
#[Group('Custom')]
#[TestDox('Charts: PredictionResult unit')]
final class PredictionResultTest extends UnitTestCase {

  /**
   * Results and their expected tier.
   *
   * @return array<string, array{int, bool, \Drupal\jpf_charts\Enum\PredictionResult}>
   *   The cases.
   */
  public static function resultsProvider(): array {
    return [
      'nothing' => [0, FALSE, PredictionResult::Loss],
      'one number' => [1, FALSE, PredictionResult::Loss],
      'lucky ball only' => [0, TRUE, PredictionResult::Refund],
      'one number + lucky ball' => [1, TRUE, PredictionResult::Refund],
      'two numbers' => [2, FALSE, PredictionResult::Win],
      'three numbers + lucky ball' => [3, TRUE, PredictionResult::Win],
      'four numbers' => [4, FALSE, PredictionResult::BigWin],
      'jackpot' => [5, TRUE, PredictionResult::BigWin],
    ];
  }

  #[Test]
  #[TestDox('fromResult() gives the homepage tiers: $_dataName')]
  #[DataProvider('resultsProvider')]
  public function fromResult(int $matches, bool $lucky, PredictionResult $expected): void {
    $this->assertSame($expected, PredictionResult::fromResult($matches, $lucky));
  }

}
