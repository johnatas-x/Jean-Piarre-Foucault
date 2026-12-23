<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\Query\SelectInterface;
use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the database service of the draws.
 */
interface DatabaseInterface {

  /**
   * Starts a select query on the draws table.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The select query.
   */
  public function selectLotto(): SelectInterface;

  /**
   * Imports the new draws of a CSV file into the database.
   *
   * The draws and the draws count of the version are saved in one transaction,
   * then the draws cache tag is invalidated.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The file version.
   * @param string|null $file_path
   *   The CSV file path, NULL for the versioned file of the version.
   *
   * @return int
   *   The number of imported draws.
   *
   * @throws \Throwable
   *   Invalid CSV file (\RuntimeException, \InvalidArgumentException or
   *   \UnexpectedValueException) or error of the draws transaction (database
   *   error included), rethrown after rollback.
   */
  public function importCsvFile(Versions $version, ?string $file_path = NULL): int;

  /**
   * Gets the last record.
   *
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   Restrict to the given version, NULL for all versions.
   *
   * @return array<string, string|null>|null
   *   Associative array of the last record, NULL if none.
   *
   * @throws \UnexpectedValueException
   *   Unexpected key or value type in the record.
   */
  public function getLastRecord(?Versions $version = NULL): ?array;

  /**
   * Gets the ID of the last record.
   *
   * @return int|null
   *   The ID, NULL if no record.
   */
  public function getLastRecordId(): ?int;

  /**
   * Gets the count of draws of the given version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   *
   * @return int
   *   Count of draws.
   */
  public function getCountRecords(Versions $version): int;

  /**
   * Updates the draws count in the versions table.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The file version.
   * @param int $new_records
   *   Number of new records.
   */
  public function updateDrawsCount(Versions $version, int $new_records): void;

}
