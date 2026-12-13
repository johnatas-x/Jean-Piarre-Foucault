<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\Utility\Error;
use Drupal\jpf_store\Batch\FillDataBatch;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\Tests\jpf_utils\Unit\BatchContainerTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LogLevel;

#[CoversClass(FillDataBatch::class)]
#[Group('Custom')]
#[TestDox('Store: FillDataBatch unit')]
final class FillDataBatchTest extends UnitTestCase {

  use BatchContainerTrait;

  private DatabaseInterface&MockObject $database;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->database = $this->createMock(DatabaseInterface::class);
  }

  #[Test]
  #[TestDox('operations() returns one operation per version string')]
  public function operationsReturnsOneOperationPerVersion(): void {
    $operations = FillDataBatch::operations(['v1', 'v2', 'v5']);

    $this->assertCount(3, $operations);
  }

  #[Test]
  #[TestDox('operations() returns empty array when no versions given')]
  public function operationsReturnsEmptyArrayWhenNoVersions(): void {
    $this->assertSame([], FillDataBatch::operations([]));
  }

  #[Test]
  #[TestDox('operations() each operation has the correct callable and Versions enum argument')]
  public function operationsEachOperationHasCorrectStructure(): void {
    $operations = FillDataBatch::operations(['v5']);
    [$callable, $args] = $operations[0];

    $this->assertSame([FillDataBatch::class, 'process'], $callable);
    $this->assertSame([Versions::Fifth], $args);
  }

  #[Test]
  #[TestDox('process() on success imports the CSV of the given version and increments success counter')]
  public function processOnSuccessImportsVersionAndIncrementsSuccessCounter(): void {
    $this->database->expects($this->once())
      ->method('importCsvFile')
      ->with(Versions::Second);
    $this->setUpBatchContainer(Database::class, $this->database);

    $context = [];
    FillDataBatch::process(Versions::Second, $context);

    $this->assertSame(1, $context['results']['success']);
    $this->assertSame(0, $context['results']['error']);
    $this->assertSame('[OK] ' . Versions::Second->filename(), $context['message']);
  }

  #[Test]
  #[TestDox('process() on exception logs it, increments error counter and sets message in context')]
  public function processOnExceptionLogsAndIncrementsErrorCounter(): void {
    $this->database->method('importCsvFile')->willThrowException(new \RuntimeException('import error'));
    $logger = $this->setUpBatchContainer(Database::class, $this->database);
    $logger->expects($this->once())
      ->method('log')
      ->with(LogLevel::ERROR, Error::DEFAULT_ERROR_MESSAGE, $this->anything());

    $context = [];
    FillDataBatch::process(Versions::Fifth, $context);

    $this->assertSame(0, $context['results']['success']);
    $this->assertSame(1, $context['results']['error']);
    $this->assertSame('[KO] import error', $context['message']);
  }

}
