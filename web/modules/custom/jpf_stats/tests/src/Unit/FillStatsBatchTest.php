<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Unit;

use Drupal\Core\Utility\Error;
use Drupal\jpf_stats\Batch\FillStatsBatch;
use Drupal\jpf_stats\Services\FillStats;
use Drupal\jpf_stats\Services\FillStatsInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\Tests\jpf_utils\Unit\BatchContainerTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LogLevel;

#[CoversClass(FillStatsBatch::class)]
#[Group('Custom')]
#[TestDox('Stats: FillStatsBatch unit')]
final class FillStatsBatchTest extends UnitTestCase {

  use BatchContainerTrait;

  private FillStatsInterface&MockObject $fillStats;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->fillStats = $this->createMock(FillStatsInterface::class);
  }

  #[Test]
  #[TestDox('operations() with balls type returns one operation per ball (1 to 49)')]
  public function operationsWithBallsTypeReturnsOneOperationPerBall(): void {
    $operations = FillStatsBatch::operations(Versions::Fifth, 'balls');

    $this->assertCount(Balls::BALL_MAX - Balls::BALL_MIN + 1, $operations);
  }

  #[Test]
  #[TestDox('operations() with lucky balls type returns one operation per lucky ball (1 to 10)')]
  public function operationsWithLuckyTypeReturnsOneOperationPerLuckyBall(): void {
    $operations = FillStatsBatch::operations(Versions::Fifth, 'lucky balls');

    $this->assertCount(Balls::LUCKY_MAX - Balls::LUCKY_MIN + 1, $operations);
  }

  #[Test]
  #[TestDox('operations() each operation contains the callable and the correct arguments')]
  public function operationsEachOperationHasCorrectStructure(): void {
    $operations = FillStatsBatch::operations(Versions::Fifth, 'balls');
    [$callable, $args] = $operations[0];

    $this->assertSame([FillStatsBatch::class, 'process'], $callable);
    $this->assertSame([Versions::Fifth, 'balls', Balls::BALL_MIN], $args);
  }

  #[Test]
  #[TestDox('process() on success fills stats of the given ball and increments success counter')]
  public function processOnSuccessFillsBallStatsAndIncrementsSuccessCounter(): void {
    $this->fillStats->expects($this->once())
      ->method('fillBallStats')
      ->with(Versions::Fourth, 'lucky balls', 7);
    $this->setUpBatchContainer(FillStats::class, $this->fillStats);

    $context = [];
    FillStatsBatch::process(Versions::Fourth, 'lucky balls', 7, $context);

    $this->assertSame(1, $context['results']['success']);
    $this->assertSame(0, $context['results']['error']);
  }

  #[Test]
  #[TestDox('process() on exception logs it, increments error counter and sets message in context')]
  public function processOnExceptionLogsAndIncrementsErrorCounter(): void {
    $this->fillStats->method('fillBallStats')->willThrowException(new \RuntimeException('stat error'));
    $logger = $this->setUpBatchContainer(FillStats::class, $this->fillStats);
    $logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, Error::DEFAULT_ERROR_MESSAGE, $this->anything());

    $context = [];
    FillStatsBatch::process(Versions::Fifth, 'balls', 5, $context);

    $this->assertSame(0, $context['results']['success']);
    $this->assertSame(1, $context['results']['error']);
    $this->assertSame('[KO] stat error', $context['message']);
  }

}
