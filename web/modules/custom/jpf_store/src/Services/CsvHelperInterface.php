<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\jpf_store\Enum\Versions;

/**
 * Interface for the CSV helper service.
 */
interface CsvHelperInterface {

  /**
   * Minimum of rows in the file (header row and at least one data row).
   */
  final public const int MIN_ROWS = 2;

  /**
   * Reads the rows of a CSV file.
   *
   * @param string $file_path
   *   The CSV file path.
   *
   * @return array<int, array<int|string, string|null>>
   *   The data rows, keyed by the header names (blank lines skipped).
   *
   * @throws \RuntimeException
   *   Unreadable file, not enough rows or a row without the header columns.
   */
  public function csvToArray(string $file_path): array;

  /**
   * Filters the CSV rows to keep only the draws newer than the last record.
   *
   * @param array<int, array<int|string, string|null>> $csv_data
   *   Full data from CSV.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   CSV version.
   * @param array<string, string|null>|null $last_record
   *   The last record of the version, NULL if none.
   *
   * @return array<int, array<string, int|string|null>>
   *   The new records, oldest first, keyed by date and draw number (YmdN).
   *
   * @throws \InvalidArgumentException
   *   Draw date not matching the date format of the version.
   * @throws \UnexpectedValueException
   *   Invalid draw date or unknown draw day.
   */
  public function arrayFilter(array $csv_data, Versions $version, ?array $last_record): array;

}
