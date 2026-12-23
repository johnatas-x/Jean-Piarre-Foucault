<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\Core\Database\Query\Insert;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\Query\Upsert;
use Drupal\Core\Database\Query\UpsertUpdateExpression;
use Drupal\Core\Database\SchemaDefinition\Column;
use Drupal\Core\Database\StatementInterface;
use Drupal\Core\Database\Transaction\TransactionManagerInterface;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\CsvHelperInterface;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\Tests\jpf_utils\Unit\TransactionTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(Database::class)]
#[Group('Custom')]
#[TestDox('Store: Database service unit')]
final class DatabaseTest extends UnitTestCase {

  use TransactionTrait;

  private Connection&MockObject $connection;
  private CsvHelperInterface&MockObject $csvHelper;
  private SchemaInterface&MockObject $schema;
  private CacheTagsInvalidatorInterface&MockObject $invalidator;
  private TransactionManagerInterface&MockObject $transactionManager;
  private Database $service;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->connection = $this->createMock(Connection::class);
    $this->csvHelper = $this->createMock(CsvHelperInterface::class);
    $this->schema = $this->createMock(SchemaInterface::class);
    $this->invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $this->transactionManager = $this->mockTransactions($this->connection);

    $this->service = new Database(
      $this->csvHelper,
      $this->connection,
      $this->schema,
      $this->invalidator,
    );
  }

  /**
   * Builds a fluent select query stub.
   *
   * @param string|null $fetch_method
   *   The statement fetch method, NULL to make execute() return NULL.
   * @param mixed $fetch_result
   *   The value returned by the fetch method.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The select stub.
   */
  private function buildSelectStub(?string $fetch_method = NULL, mixed $fetch_result = NULL): SelectInterface&MockObject {
    $statement = NULL;

    if ($fetch_method !== NULL) {
      $statement = $this->createMock(StatementInterface::class);
      $statement->method($fetch_method)->willReturn($fetch_result);
    }

    $select = $this->createMock(SelectInterface::class);
    $select->method('fields')->willReturnSelf();
    $select->method('condition')->willReturnSelf();
    $select->method('orderBy')->willReturnSelf();
    $select->method('range')->willReturnSelf();
    $select->method('execute')->willReturn($statement);

    return $select;
  }

  /**
   * Expects a single upsert of the versions table and captures its fields.
   *
   * @param \ArrayObject<int|string, mixed> $fields
   *   The upserted fields, filled when fields() is called.
   * @param \ArrayObject<int, mixed> $values
   *   The upserted values, filled when values() is called.
   */
  private function expectVersionsUpsert(\ArrayObject $fields, \ArrayObject $values): void {
    $upsert = $this->createMock(Upsert::class);
    $upsert->expects($this->once())->method('key')->with('version')->willReturnSelf();
    $upsert->expects($this->once())
      ->method('fields')
      ->willReturnCallback(static function (array $upsert_fields) use ($fields, $upsert): Upsert {
        $fields->exchangeArray($upsert_fields);

        return $upsert;
      });
    $upsert->expects($this->once())
      ->method('values')
      ->willReturnCallback(static function (array $upsert_values) use ($values, $upsert): Upsert {
        $values->exchangeArray($upsert_values);

        return $upsert;
      });
    $upsert->expects($this->once())->method('execute');

    $this->connection->expects($this->once())
      ->method('upsert')
      ->with(SchemaInterface::LOTTO_VERSIONS)
      ->willReturn($upsert);
  }

  #[Test]
  #[TestDox('selectLotto() calls connection->select() with correct table and alias')]
  public function selectLottoCallsConnectionSelectWithCorrectArgs(): void {
    $select = $this->createMock(SelectInterface::class);
    $this->connection->expects($this->once())
      ->method('select')
      ->with(SchemaInterface::LOTTO_DRAWS_TABLE, SchemaInterface::LOTTO_TABLE_ALIAS)
      ->willReturn($select);

    $this->assertSame($select, $this->service->selectLotto());
  }

  #[Test]
  #[TestDox('getLastRecord() returns null when execute() returns null')]
  public function getLastRecordReturnsNullWhenExecuteReturnsNull(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub());

    $this->assertNull($this->service->getLastRecord());
  }

  #[Test]
  #[TestDox('getLastRecord() returns null when fetchAssoc() returns false (no record)')]
  public function getLastRecordReturnsNullWhenFetchAssocReturnsFalse(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub('fetchAssoc', FALSE));

    $this->assertNull($this->service->getLastRecord());
  }

  #[Test]
  #[TestDox('getLastRecord() without version returns the last record of all versions')]
  public function getLastRecordWithoutVersionHasNoVersionCondition(): void {
    $record = ['id' => '42', 'version' => 'v5', 'ball_6' => NULL];
    $select = $this->buildSelectStub('fetchAssoc', $record);
    $select->expects($this->never())->method('condition');
    $select->expects($this->once())->method('orderBy')->with('id', 'DESC')->willReturnSelf();
    $this->connection->method('select')->willReturn($select);

    $this->assertSame($record, $this->service->getLastRecord());
  }

  #[Test]
  #[TestDox('getLastRecord() with version restricts the query to that version')]
  public function getLastRecordWithVersionAddsVersionCondition(): void {
    $record = ['id' => '7', 'version' => 'v2'];
    $select = $this->buildSelectStub('fetchAssoc', $record);
    $select->expects($this->once())->method('condition')->with('version', 'v2')->willReturnSelf();
    $this->connection->method('select')->willReturn($select);

    $this->assertSame($record, $this->service->getLastRecord(Versions::Second));
  }

  #[Test]
  #[TestDox('getLastRecord() throws UnexpectedValueException when record has non-string key')]
  public function getLastRecordThrowsOnNonStringKey(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub('fetchAssoc', [0 => 'value']));

    $this->expectException(\UnexpectedValueException::class);
    (void) $this->service->getLastRecord();
  }

  #[Test]
  #[TestDox('getLastRecordId() returns null when execute() returns null')]
  public function getLastRecordIdReturnsNullWhenExecuteReturnsNull(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub());

    $this->assertNull($this->service->getLastRecordId());
  }

  #[Test]
  #[TestDox('getLastRecordId() returns int when fetchField() returns a numeric string')]
  public function getLastRecordIdReturnsIntForNumericResult(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub('fetchField', '42'));

    $this->assertSame(42, $this->service->getLastRecordId());
  }

  #[Test]
  #[TestDox('getCountRecords() returns 0 when execute() returns null')]
  public function getCountRecordsReturnsZeroWhenExecuteReturnsNull(): void {
    $this->connection->method('select')->willReturn($this->buildSelectStub());

    $this->assertSame(0, $this->service->getCountRecords(Versions::Fifth));
  }

  #[Test]
  #[TestDox('getCountRecords() returns correct int when fetchField() returns numeric string')]
  public function getCountRecordsReturnsCorrectIntForNumericResult(): void {
    $select = $this->buildSelectStub('fetchField', '150');
    $select->expects($this->once())->method('condition')->with('version', 'v5')->willReturnSelf();
    $this->connection->method('select')->with(SchemaInterface::LOTTO_VERSIONS)->willReturn($select);

    $this->assertSame(150, $this->service->getCountRecords(Versions::Fifth));
  }

  #[Test]
  #[TestDox('updateDrawsCount() inserts the version row, or increments its draws_count in SQL')]
  public function updateDrawsCountUpsertsVersionRow(): void {
    $fields = new \ArrayObject();
    $values = new \ArrayObject();
    $this->expectVersionsUpsert($fields, $values);
    $this->connection->expects($this->never())->method('select');

    $this->service->updateDrawsCount(Versions::Fifth, 5);

    $this->assertSame('version', $fields[0]);
    $this->assertInstanceOf(UpsertUpdateExpression::class, $fields['draws_count']);
    $this->assertSame(
      'COALESCE({' . SchemaInterface::LOTTO_VERSIONS . '}.[draws_count], 0) + :new_records',
      $fields['draws_count']->expression,
    );
    $this->assertSame([':new_records' => 5], $fields['draws_count']->arguments);
    $this->assertSame(['v5', 5], $values->getArrayCopy());
  }

  #[Test]
  #[TestDox('importCsvFile() returns 0 without inserting nor invalidating when arrayFilter() returns no data')]
  public function importCsvFileReturnsEarlyWhenNoFilteredData(): void {
    $this->csvHelper->method('csvToArray')->willReturn([]);
    $this->csvHelper->method('arrayFilter')->willReturn([]);
    $this->connection->method('select')->willReturn($this->buildSelectStub());
    $this->connection->expects($this->never())->method('insert');
    $this->connection->expects($this->never())->method('upsert');
    $this->connection->expects($this->never())->method('startTransaction');
    $this->invalidator->expects($this->never())->method('invalidateTags');

    $this->assertSame(0, $this->service->importCsvFile(Versions::Fifth));
  }

  #[Test]
  #[TestDox('importCsvFile() reads the given file path instead of the versioned file')]
  public function importCsvFileReadsGivenFilePath(): void {
    $this->csvHelper->expects($this->once())
      ->method('csvToArray')
      ->with('/tmp/loto_201911.csv')
      ->willReturn([]);
    $this->csvHelper->method('arrayFilter')->willReturn([]);
    $this->connection->method('select')->willReturn($this->buildSelectStub());

    $this->service->importCsvFile(Versions::Fifth, '/tmp/loto_201911.csv');
  }

  #[Test]
  #[TestDox('importCsvFile() inserts new records and updates draws count in a transaction, then invalidates the draws cache tag')]
  public function importCsvFileInsertsRecordsAndUpdatesDrawsCount(): void {
    $csv_data = [['date_de_tirage' => '04/11/2023']];
    $last_record = ['id' => '42', 'version' => 'v5'];
    $records = [
      202311041 => ['version' => 'v5', 'year' => 2023],
      202311061 => ['version' => 'v5', 'year' => 2023],
    ];

    $this->csvHelper->expects($this->once())
      ->method('csvToArray')
      ->with(Versions::Fifth->filePath())
      ->willReturn($csv_data);
    $this->csvHelper->expects($this->once())
      ->method('arrayFilter')
      ->with($csv_data, Versions::Fifth, $last_record)
      ->willReturn($records);
    $this->schema->method('lottoDrawsColumns')->willReturn([
      Column::serial(name: 'id'),
      Column::char(name: 'version'),
      Column::int(name: 'year'),
    ]);

    // Last record is searched in the imported version only.
    $select = $this->buildSelectStub('fetchAssoc', $last_record);
    $select->expects($this->once())->method('condition')->with('version', 'v5')->willReturnSelf();
    $this->connection->method('select')->willReturn($select);

    $values = [];
    $insert = $this->createMock(Insert::class);
    $insert->expects($this->once())->method('fields')->with(['version', 'year'])->willReturnSelf();
    $insert->expects($this->exactly(2))
      ->method('values')
      ->willReturnCallback(static function (array $record) use (&$values, $insert): Insert {
        $values[] = $record;

        return $insert;
      });
    $insert->expects($this->once())->method('execute');
    $this->connection->expects($this->once())->method('insert')
      ->with(SchemaInterface::LOTTO_DRAWS_TABLE)
      ->willReturn($insert);

    $versions_fields = new \ArrayObject();
    $versions_values = new \ArrayObject();
    $this->expectVersionsUpsert($versions_fields, $versions_values);
    $this->transactionManager->expects($this->once())->method('unpile')->with('drupal_transaction', '1');
    $this->transactionManager->expects($this->never())->method('rollback');
    $this->invalidator->expects($this->once())
      ->method('invalidateTags')
      ->with([SchemaInterface::LOTTO_DRAWS_CACHE_TAG]);

    $this->assertSame(2, $this->service->importCsvFile(Versions::Fifth));
    $this->assertSame(array_values($records), $values);
    $this->assertSame(['v5', 2], $versions_values->getArrayCopy());
  }

  #[Test]
  #[TestDox('importCsvFile() rolls back the draws and rethrows when the draws count update fails, cache kept')]
  public function importCsvFileRollsBackOnError(): void {
    $this->csvHelper->method('csvToArray')->willReturn([['date_de_tirage' => '04/11/2023']]);
    $this->csvHelper->method('arrayFilter')->willReturn([202311041 => ['version' => 'v5', 'year' => 2023]]);
    $this->schema->method('lottoDrawsColumns')->willReturn([Column::serial(name: 'id'), Column::char(name: 'version')]);
    $this->connection->method('select')->willReturn($this->buildSelectStub());

    $insert = $this->createMock(Insert::class);
    $insert->method('fields')->willReturnSelf();
    $insert->method('values')->willReturnSelf();
    $insert->expects($this->once())->method('execute');
    $this->connection->method('insert')->willReturn($insert);
    $this->connection->method('upsert')->willThrowException(new DatabaseExceptionWrapper('Upsert failed'));

    $this->transactionManager->expects($this->once())->method('rollback')->with('drupal_transaction', '1');
    $this->transactionManager->expects($this->never())->method('unpile');
    $this->invalidator->expects($this->never())->method('invalidateTags');
    $this->expectException(DatabaseExceptionWrapper::class);
    $this->expectExceptionMessage('Upsert failed');

    $this->service->importCsvFile(Versions::Fifth);
  }

}
