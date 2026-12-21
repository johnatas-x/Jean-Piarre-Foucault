<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Services;

use Drupal\Component\Datetime\DateTimePlus;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_utils\Enum\Days;

/**
 * Methods for CSV manipulations.
 */
readonly class CsvHelper implements CsvHelperInterface {

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function csvToArray(string $file_path): array {
    $data = [];

    $handle = fopen($file_path, 'rb');

    if ($handle === FALSE) {
      return $data;
    }

    while (!feof($handle)) {
      $line = fgets($handle);

      if (!is_string($line)) {
        continue;
      }

      $data[] = str_getcsv(string: $line, separator: ';', escape: '');
    }

    fclose($handle);

    $count = count($data);

    if ($count < self::MIN_ROWS) {
      throw new \RuntimeException('Not enough data in the CSV file');
    }

    $combined = [];

    /** @var non-empty-list<string> $headers */
    $headers = array_first($data);

    for ($increment = 1; $increment < $count; $increment++) {
      $combined[] = array_combine($headers, $data[$increment]);
    }

    return $combined;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function arrayFilter(array $csv_data, Versions $version, array|bool|null $last_record): array {
    $data_to_insert = [];

    foreach ($csv_data as $row) {
      $csv_date = $row['date_de_tirage'];

      if (!is_string($csv_date)) {
        continue;
      }

      $record = $this->buildRecord($row, $version, $csv_date);

      if (is_array($last_record) && $this->isSameRecord($record, $last_record)) {
        break;
      }

      // Same date can hold two draws (v1), so the draw number is in the key.
      $key = (int) sprintf('%04d%02d%02d%d', $record['year'], $record['month'], $record['day'], $record['which_draw']);
      $data_to_insert[$key] = $record;
    }

    ksort($data_to_insert);

    return $data_to_insert;
  }

  /**
   * Build a DB record from a CSV row.
   *
   * @param array<int|string, string|null> $row
   *   The CSV row.
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   CSV version.
   * @param string $csv_date
   *   The draw date in CSV format.
   *
   * @return array<string, int|string|null>
   *   The record.
   */
  private function buildRecord(array $row, Versions $version, string $csv_date): array {
    // Reset time fields, so the date is deterministic.
    $draw_date = DateTimePlus::createFromFormat($version->dateFormat(), $csv_date)->setTime(0, 0);
    $day_of_week = Days::fromMethod($version->dayMethod(), $row['jour_de_tirage'] ?? NULL);

    if (!$day_of_week instanceof Days) {
      throw new \UnexpectedValueException(sprintf('Unknown draw day for date %s.', $csv_date));
    }

    $record = [
      'version' => $version->value,
      'year' => (int) $draw_date->format('Y'),
      'month' => (int) $draw_date->format('m'),
      'day' => (int) $draw_date->format('d'),
      'which_draw' => !empty($row['1er_ou_2eme_tirage'])
        ? (int) $row['1er_ou_2eme_tirage']
        : 1,
      'day_of_week' => $day_of_week->capitalizeFrenchLabel(),
    ];

    foreach (Balls::cases() as $ball) {
      // Complementary and lucky balls share the same column.
      if (!empty($record[$ball->columnName()])) {
        continue;
      }

      $record[$ball->columnName()] = !empty($row[$ball->csvName()])
        ? (int) $row[$ball->csvName()]
        : NULL;
    }

    return $record;
  }

  /**
   * Check if a record matches the last record stored in DB.
   *
   * @param array<string, int|string|null> $record
   *   The record built from CSV.
   * @param array<string, string|null> $last_record
   *   The last record stored in DB.
   *
   * @return bool
   *   TRUE if all record values match the stored ones.
   */
  private function isSameRecord(array $record, array $last_record): bool {
    return array_all(
      $record,
      static fn (int|string|null $value, string $key): bool => (
        array_key_exists(
          $key,
          $last_record,
        )
        && (string) $value === (string) $last_record[$key]
      ),
    );
  }

}
