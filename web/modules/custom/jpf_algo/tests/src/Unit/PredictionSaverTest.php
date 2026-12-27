<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\Core\Database\Query\Delete;
use Drupal\Core\Database\Query\Insert;
use Drupal\Core\Database\Transaction\TransactionManagerInterface;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_algo\Services\PredictionSaver;
use Drupal\jpf_store\Enum\Versions;
use Drupal\Tests\jpf_utils\Unit\TransactionTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(PredictionSaver::class)]
#[Group('Custom')]
#[TestDox('Algo: PredictionSaver unit')]
final class PredictionSaverTest extends UnitTestCase {

  use TransactionTrait;

  private Connection&MockObject $connection;
  private TransactionManagerInterface&MockObject $transactionManager;
  private Delete&MockObject $delete;
  private Insert&MockObject $insert;
  private CacheTagsInvalidatorInterface&MockObject $invalidator;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->delete = $this->createMock(Delete::class);
    $this->delete->method('condition')->willReturnSelf();
    $this->insert = $this->createMock(Insert::class);
    $this->insert->method('fields')->willReturnSelf();
    $this->connection = $this->createMock(Connection::class);
    $this->transactionManager = $this->mockTransactions($this->connection);
    $this->connection->method('delete')->with(Prediction::LOTTO_PREDICT_TABLE)->willReturn($this->delete);
    $this->connection->method('insert')->with(Prediction::LOTTO_PREDICT_TABLE)->willReturn($this->insert);
    $this->invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
  }

  #[Test]
  #[TestDox('save() replaces the prediction of the draw in a transaction, then invalidates the caches')]
  public function saveReplacesPrediction(): void {
    $this->delete->expects($this->once())->method('condition')->with('draw_id', 7708);
    $this->delete->expects($this->once())->method('execute');
    $this->insert->expects($this->once())->method('fields')->with([
      'draw_id' => 7708,
      'version' => 'v5',
      'weights' => NULL,
      'ball_0' => 7,
      'ball_1' => 3,
      'ball_2' => 12,
      'ball_3' => 25,
      'ball_4' => 33,
      'ball_5' => 41,
    ]);
    $this->insert->expects($this->once())->method('execute');
    $this->transactionManager->expects($this->once())->method('unpile')->with('drupal_transaction', '1');
    $this->transactionManager->expects($this->never())->method('rollback');
    $this->invalidator->expects($this->once())->method('invalidateTags')->with(['homepage_data', 'prediction_list']);

    new PredictionSaver($this->connection, $this->invalidator)->save(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7);
  }

  #[Test]
  #[TestDox('save() stores the weights of the criteria in JSON')]
  public function saveEncodesWeights(): void {
    $this->delete->expects($this->once())->method('execute');
    $this->transactionManager->expects($this->once())->method('unpile');
    $this->invalidator->expects($this->once())->method('invalidateTags');
    $this->insert->expects($this->once())
      ->method('fields')
      ->with($this->callback(
        static fn (array $fields): bool => $fields['weights'] === '{"balls":{"day":0.25,"delay":0.75},"lucky":{"day":1.0}}',
      ));
    $weights = ['balls' => ['day' => 0.25, 'delay' => 0.75], 'lucky' => ['day' => 1.0]];

    new PredictionSaver($this->connection, $this->invalidator)->save(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7, $weights);
  }

  #[Test]
  #[TestDox('save() rolls back and throws a database exception on an error, caches kept')]
  public function saveRollsBackOnError(): void {
    $this->delete->expects($this->once())->method('execute');
    $this->insert->expects($this->once())->method('execute')->willThrowException(new DatabaseExceptionWrapper('Insert failed'));
    $this->transactionManager->expects($this->once())->method('rollback')->with('drupal_transaction', '1');
    $this->transactionManager->expects($this->never())->method('unpile');
    $this->invalidator->expects($this->never())->method('invalidateTags');
    $this->expectException(DatabaseExceptionWrapper::class);
    $this->expectExceptionMessage('Unable to save the prediction: Insert failed');

    new PredictionSaver($this->connection, $this->invalidator)->save(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7);
  }

  #[Test]
  #[TestDox('save() rolls back and wraps a non database error')]
  public function saveWrapsOtherErrors(): void {
    $this->delete->expects($this->once())->method('execute')->willThrowException(new \LogicException('Unexpected'));
    $this->insert->expects($this->never())->method('execute');
    $this->transactionManager->expects($this->once())->method('rollback');
    $this->invalidator->expects($this->never())->method('invalidateTags');

    try {
      new PredictionSaver($this->connection, $this->invalidator)->save(Versions::Fifth, 7708, [3, 12, 25, 33, 41], 7);
      $this->fail('No exception thrown.');
    }
    catch (DatabaseExceptionWrapper $exception) {
      $this->assertInstanceOf(\LogicException::class, $exception->getPrevious());
    }
  }

}
