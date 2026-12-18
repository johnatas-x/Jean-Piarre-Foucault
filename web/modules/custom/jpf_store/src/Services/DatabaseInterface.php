<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Core\Database\Query\SelectInterface;
use Drupal\jpf_store\Enum\Versions;

/**
 * Provides an interface for all database methods.
 */
interface DatabaseInterface {

  /**
   * Init a select query in lotto draws table.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The select query.
   */
  public function selectLotto(): SelectInterface;

  /**
   * Import data from CSV file to database.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The file version.
   * @param string|null $filePath
   *   The CSV file path, NULL for the versioned file of the version.
   *
   * @throws \Exception
   */
  public function importCsvFile(Versions $version, ?string $filePath = NULL): void;

  /**
   * Get the last record.
   *
   * @param \Drupal\jpf_store\Enum\Versions|null $version
   *   Restrict to the given version, NULL for all versions.
   *
   * @return array<string, string|null>|bool|null
   *   Associative array of the last record.
   */
  public function getLastRecord(?Versions $version = NULL): array|bool|null;

  /**
   * Get the ID of the last record.
   *
   * @return int|null
   *   The ID, NULL if no record.
   */
  public function getLastRecordId(): ?int;

  /**
   * Get count of draws for the given version.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   *
   * @return int
   *   Count of draws.
   */
  public function getCountRecords(Versions $version): int;

  /**
   * Update draws count in version table.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The file version.
   * @param int $new_records
   *   Number of new records.
   */
  public function updateDrawsCount(Versions $version, int $new_records): void;

}
