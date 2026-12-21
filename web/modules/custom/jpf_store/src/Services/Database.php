<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\Query\UpsertUpdateExpression;
use Drupal\jpf_store\Enum\Versions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Database methods for this module.
 */
readonly class Database implements DatabaseInterface {

  /**
   * The Database constructor.
   *
   * @param \Drupal\jpf_store\Services\CsvHelperInterface $csvHelper
   *   The CSV Helper methods.
   * @param \Drupal\Core\Database\Connection $databaseConnection
   *   The database connection.
   * @param \Drupal\jpf_store\Services\SchemaInterface $schema
   *   The custom schema service.
   */
  public function __construct(
    #[Autowire(service: CsvHelper::class)]
    private CsvHelperInterface $csvHelper,
    private Connection $databaseConnection,
    #[Autowire(service: Schema::class)]
    private SchemaInterface $schema,
  ) {}

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function selectLotto(): SelectInterface {
    return $this->databaseConnection->select(SchemaInterface::LOTTO_DRAWS_TABLE, SchemaInterface::LOTTO_TABLE_ALIAS);
  }

  /**
   * {@inheritdoc}
   */
  public function importCsvFile(Versions $version, ?string $filePath = NULL): void {
    $data = $this->csvHelper->csvToArray($filePath ?? $version->filePath());
    $last_record = $this->getLastRecord($version);
    $needed_data = $this->csvHelper->arrayFilter($data, $version, $last_record);

    if (count($needed_data) === 0) {
      return;
    }

    // The first column (ID) is auto-incremented.
    $database_columns = $this->schema->lottoDrawsColumns()
      |> (static fn (array $columns): array => array_column($columns, 'name'))
      |> (static fn (array $columns): array => array_slice($columns, 1));

    $query = $this->databaseConnection
      ->insert(SchemaInterface::LOTTO_DRAWS_TABLE)
      ->fields($database_columns);

    foreach ($needed_data as $record) {
      $query->values($record);
    }

    $query->execute();

    $this->updateDrawsCount($version, count($needed_data));
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function getLastRecord(?Versions $version = NULL): array|bool|null {
    $query = $this->selectLotto()
      ->fields(SchemaInterface::LOTTO_TABLE_ALIAS);

    if ($version instanceof Versions) {
      $query->condition('version', $version->value);
    }

    $record = $query->orderBy('id', 'DESC')
      ->range(0, 1)
      ->execute()
      ?->fetchAssoc();

    if (is_bool($record) || is_null($record)) {
      return $record;
    }

    $validated_record = [];

    foreach ($record as $key => $value) {
      if (!is_string($key) || (!is_string($value) && !is_null($value))) {
        throw new \UnexpectedValueException('Bad type.');
      }

      $validated_record[$key] = $value;
    }

    return $validated_record;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function getLastRecordId(): ?int {
    $record = $this->selectLotto()
      ->fields(SchemaInterface::LOTTO_TABLE_ALIAS, ['id'])
      ->orderBy('id', 'DESC')
      ->range(0, 1)
      ->execute()
      ?->fetchField();

    return is_numeric($record)
      ? (int) $record
      : NULL;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function getCountRecords(Versions $version): int {
    $records = $this->databaseConnection
      ->select(SchemaInterface::LOTTO_VERSIONS, 'lv')
      ->fields('lv', ['draws_count'])
      ->condition('version', $version->value)
      ->execute()
      ?->fetchField();

    return is_numeric($records)
      ? (int) $records
      : 0;
  }

  /**
   * {@inheritdoc}
   */
  public function updateDrawsCount(Versions $version, int $new_records): void {
    // Inserts the version row if it is missing, increments its count otherwise.
    $this->databaseConnection
      ->upsert(SchemaInterface::LOTTO_VERSIONS)
      ->key('version')
      ->fields([
        0 => 'version',
        'draws_count' => new UpsertUpdateExpression(
          'COALESCE({' . SchemaInterface::LOTTO_VERSIONS . '}.[draws_count], 0) + :new_records',
          [':new_records' => $new_records],
        ),
      ])
      ->values([$version->value, $new_records])
      ->execute();
  }

}
