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
    $handle = is_readable($file_path)
      ? fopen($file_path, 'rb')
      : FALSE;

    if ($handle === FALSE) {
      throw new \RuntimeException(sprintf('Cannot read the CSV file %s.', $file_path));
    }

    $rows = [];

    while (($row = fgetcsv($handle, separator: ';', escape: '')) !== FALSE) {
      // A blank line is a single NULL field.
      if ($row === [NULL]) {
        continue;
      }

      $rows[] = $row;
    }

    fclose($handle);

    if (count($rows) < self::MIN_ROWS) {
      throw new \RuntimeException('Not enough data in the CSV file');
    }

    /** @var non-empty-list<string> $headers */
    $headers = array_shift($rows);
    $combined = [];

    foreach ($rows as $index => $row) {
      if (count($row) !== count($headers)) {
        throw new \RuntimeException(sprintf('Unexpected columns count in data row %d of the CSV file.', $index + 1));
      }

      $combined[] = array_combine($headers, $row);
    }

    return $combined;
  }

  /**
   * {@inheritdoc}
   */
  #[\NoDiscard]
  public function arrayFilter(array $csv_data, Versions $version, ?array $last_record): array {
    // Compared by date, not by values: a corrected draw is not imported twice.
    $last_key = $last_record === NULL
      ? 0
      : $this->drawKey($last_record);
    $data_to_insert = [];

    foreach ($csv_data as $row) {
      $csv_date = $row['date_de_tirage'] ?? NULL;

      if (!is_string($csv_date)) {
        continue;
      }

      $record = $this->buildRecord($row, $version, $csv_date);
      $key = $this->drawKey($record);

      // Already imported: the CSV holds all the draws of the version.
      if ($key <= $last_key) {
        continue;
      }

      $data_to_insert[$key] = $record;
    }

    ksort($data_to_insert);

    return $data_to_insert;
  }

  /**
   * Builds a DB record from a CSV row.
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
   *
   * @throws \InvalidArgumentException
   *   Draw date not matching the date format of the version.
   * @throws \UnexpectedValueException
   *   Invalid draw date or unknown draw day.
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
   * Gets the sortable key of a draw: date and draw number of the day (YmdN).
   *
   * Same date can hold two draws (v1), so the draw number is in the key.
   *
   * @param array<string, int|string|null> $record
   *   The draw record, built from the CSV or fetched from the DB.
   *
   * @return int
   *   The key.
   */
  private function drawKey(array $record): int {
    return (int) sprintf(
      '%04d%02d%02d%d',
      (int) ($record['year'] ?? 0),
      (int) ($record['month'] ?? 0),
      (int) ($record['day'] ?? 0),
      (int) ($record['which_draw'] ?? 1),
    );
  }

}
