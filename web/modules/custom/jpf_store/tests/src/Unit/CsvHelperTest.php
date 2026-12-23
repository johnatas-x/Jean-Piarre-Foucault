<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\CsvHelper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(CsvHelper::class)]
#[Group('Custom')]
#[TestDox('Store: CsvHelper service unit')]
final class CsvHelperTest extends UnitTestCase {

  private CsvHelper $service;

  /**
   * Temporary files to delete after each test.
   *
   * @var list<string>
   */
  private array $tempFiles = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->service = new CsvHelper();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    foreach ($this->tempFiles as $path) {
      if (file_exists($path)) {
        unlink($path);
      }
    }

    parent::tearDown();
  }

  /**
   * Writes content to a temp file (deleted in tearDown).
   *
   * @param string $content
   *   The file content.
   *
   * @return string
   *   The file path.
   */
  private function writeTempCsv(string $content): string {
    $path = (string) tempnam(sys_get_temp_dir(), 'jpf_csv_test_');
    file_put_contents($path, $content);
    $this->tempFiles[] = $path;

    return $path;
  }

  /**
   * Builds a v5 CSV row (FDJ format).
   *
   * @param string $date
   *   Draw date (d/m/Y).
   * @param string $day
   *   Uppercase French day label.
   * @param list<string> $balls
   *   The 5 balls.
   * @param string $lucky
   *   The lucky ball.
   *
   * @return array<string, string>
   *   The row.
   */
  private function buildV5Row(string $date, string $day, array $balls, string $lucky): array {
    return [
      'jour_de_tirage' => $day,
      'date_de_tirage' => $date,
      'boule_1' => $balls[0],
      'boule_2' => $balls[1],
      'boule_3' => $balls[2],
      'boule_4' => $balls[3],
      'boule_5' => $balls[4],
      'numero_chance' => $lucky,
    ];
  }

  /**
   * Builds a v1 CSV row (FDJ format, two draws per date).
   *
   * @param string $date
   *   Draw date (Ymd).
   * @param string $which_draw
   *   Draw number of the day (1 or 2).
   * @param string $first_ball
   *   The first ball, other balls are fixed.
   *
   * @return array<string, string>
   *   The row.
   */
  private function buildV1Row(string $date, string $which_draw, string $first_ball): array {
    return [
      '1er_ou_2eme_tirage' => $which_draw,
      'jour_de_tirage' => 'SA',
      'date_de_tirage' => $date,
      'boule_1' => $first_ball,
      'boule_2' => '2',
      'boule_3' => '3',
      'boule_4' => '4',
      'boule_5' => '5',
      'boule_6' => '6',
      'boule_complementaire' => '7',
    ];
  }

  #[Test]
  #[TestDox('csvToArray() throws RuntimeException when the file cannot be read')]
  public function csvToArrayThrowsWhenFileNotFound(): void {
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Cannot read the CSV file /nonexistent/path/file.csv.');

    (void) $this->service->csvToArray('/nonexistent/path/file.csv');
  }

  #[Test]
  #[TestDox('csvToArray() throws RuntimeException when file has fewer than 2 rows')]
  public function csvToArrayThrowsWhenFileTooShort(): void {
    $path = $this->writeTempCsv("date_de_tirage;boule_1\n");

    $this->expectException(\RuntimeException::class);
    (void) $this->service->csvToArray($path);
  }

  #[Test]
  #[TestDox('csvToArray() returns combined header+row array for valid CSV')]
  public function csvToArrayReturnsCombinedArrayForValidCsv(): void {
    $path = $this->writeTempCsv("date_de_tirage;boule_1\n04/11/2023;7\n");

    $result = $this->service->csvToArray($path);

    $this->assertSame([['date_de_tirage' => '04/11/2023', 'boule_1' => '7']], $result);
  }

  #[Test]
  #[TestDox('csvToArray() skips blank lines and handles CRLF line endings')]
  public function csvToArraySkipsBlankLines(): void {
    $path = $this->writeTempCsv("date_de_tirage;boule_1\r\n\r\n04/11/2023;7\r\n\n06/11/2023;8\r\n\r\n");

    $result = $this->service->csvToArray($path);

    $this->assertSame([
      ['date_de_tirage' => '04/11/2023', 'boule_1' => '7'],
      ['date_de_tirage' => '06/11/2023', 'boule_1' => '8'],
    ], $result);
  }

  #[Test]
  #[TestDox('csvToArray() throws RuntimeException when a row has not the header columns count')]
  public function csvToArrayThrowsOnColumnsCountMismatch(): void {
    $path = $this->writeTempCsv("date_de_tirage;boule_1\n04/11/2023;7\n06/11/2023\n");

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('Unexpected columns count in data row 2 of the CSV file.');

    (void) $this->service->csvToArray($path);
  }

  #[Test]
  #[TestDox('arrayFilter() returns empty array when csv_data is empty')]
  public function arrayFilterReturnsEmptyArrayWhenCsvDataIsEmpty(): void {
    $this->assertSame([], $this->service->arrayFilter([], Versions::Fifth, NULL));
  }

  #[Test]
  #[TestDox('arrayFilter() skips rows where date_de_tirage is not a string')]
  public function arrayFilterSkipsRowsWithNonStringDate(): void {
    $row = ['date_de_tirage' => NULL, 'boule_1' => '7'];

    $this->assertSame([], $this->service->arrayFilter([$row], Versions::Fifth, NULL));
  }

  #[Test]
  #[TestDox('arrayFilter() maps a valid row to a record keyed by YYYYMMDD + draw number')]
  public function arrayFilterMapsValidRowToRecord(): void {
    $row = $this->buildV5Row('04/11/2023', 'SAMEDI', ['7', '12', '23', '34', '45'], '5');

    $result = $this->service->arrayFilter([$row], Versions::Fifth, NULL);

    $this->assertSame([
      202311041 => [
        'version' => 'v5',
        'year' => 2023,
        'month' => 11,
        'day' => 4,
        'which_draw' => 1,
        'day_of_week' => 'Samedi',
        'ball_1' => 7,
        'ball_2' => 12,
        'ball_3' => 23,
        'ball_4' => 34,
        'ball_5' => 45,
        'ball_6' => NULL,
        'ball_0' => 5,
      ],
    ], $result);
  }

  #[Test]
  #[TestDox('arrayFilter() throws UnexpectedValueException on unknown draw day')]
  public function arrayFilterThrowsOnUnknownDay(): void {
    $row = $this->buildV5Row('04/11/2023', 'UNKNOWN', ['7', '12', '23', '34', '45'], '5');

    $this->expectException(\UnexpectedValueException::class);
    (void) $this->service->arrayFilter([$row], Versions::Fifth, NULL);
  }

  #[Test]
  #[TestDox('arrayFilter() keeps only rows newer than last_record (CSV is newest-first), oldest first')]
  public function arrayFilterKeepsOnlyRowsNewerThanLastRecord(): void {
    $newest = $this->buildV5Row('11/11/2023', 'SAMEDI', ['1', '2', '3', '4', '5'], '6');
    $newer = $this->buildV5Row('06/11/2023', 'LUNDI', ['8', '9', '10', '11', '13'], '2');
    $match = $this->buildV5Row('04/11/2023', 'SAMEDI', ['7', '12', '23', '34', '45'], '3');
    $older = $this->buildV5Row('01/11/2023', 'MERCREDI', ['14', '15', '16', '17', '18'], '4');
    // Values as fetched from DB (strings).
    $last_record = [
      'id' => '1234',
      'version' => 'v5',
      'year' => '2023',
      'month' => '11',
      'day' => '4',
      'which_draw' => '1',
      'day_of_week' => 'Samedi',
      'ball_1' => '7',
      'ball_2' => '12',
      'ball_3' => '23',
      'ball_4' => '34',
      'ball_5' => '45',
      'ball_6' => NULL,
      'ball_0' => '3',
    ];

    $result = $this->service->arrayFilter([$newest, $newer, $match, $older], Versions::Fifth, $last_record);

    $this->assertSame([202311061, 202311111], array_keys($result));
    $this->assertSame(8, $result[202311061]['ball_1']);
    $this->assertSame(1, $result[202311111]['ball_1']);
  }

  #[Test]
  #[TestDox('arrayFilter() compares the draw dates: a corrected last draw is not imported again')]
  public function arrayFilterComparesDrawDatesNotValues(): void {
    $newer = $this->buildV5Row('06/11/2023', 'LUNDI', ['8', '9', '10', '11', '13'], '2');
    // Same date as the last record, different values (corrected by FDJ).
    $corrected = $this->buildV5Row('04/11/2023', 'SAMEDI', ['7', '12', '23', '34', '46'], '3');
    $older = $this->buildV5Row('01/11/2023', 'MERCREDI', ['14', '15', '16', '17', '18'], '4');
    $last_record = ['id' => '1234', 'version' => 'v5', 'year' => '2023', 'month' => '11', 'day' => '4', 'which_draw' => '1'];

    $result = $this->service->arrayFilter([$newer, $corrected, $older], Versions::Fifth, $last_record);

    $this->assertSame([202311061], array_keys($result));
  }

  #[Test]
  #[TestDox('arrayFilter() keeps the second draw of the date of the last record (v1)')]
  public function arrayFilterKeepsSecondDrawOfLastRecordDate(): void {
    $rows = [
      $this->buildV1Row('20081004', '2', '33'),
      $this->buildV1Row('20081004', '1', '36'),
    ];
    $last_record = ['id' => '1', 'version' => 'v1', 'year' => '2008', 'month' => '10', 'day' => '4', 'which_draw' => '1'];

    $result = $this->service->arrayFilter($rows, Versions::First, $last_record);

    $this->assertSame([200810042], array_keys($result));
  }

  #[Test]
  #[TestDox('arrayFilter() keeps both draws of a same date (v1), ordered by draw number')]
  public function arrayFilterKeepsTwoDrawsOfSameDate(): void {
    // FDJ order: newest first, second draw of the day before the first one.
    $rows = [
      $this->buildV1Row('20081004', '2', '33'),
      $this->buildV1Row('20081004', '1', '36'),
      $this->buildV1Row('20081001', '2', '41'),
    ];

    $result = $this->service->arrayFilter($rows, Versions::First, NULL);

    $this->assertSame([200810012, 200810041, 200810042], array_keys($result));
    $this->assertSame([41, 36, 33], array_column($result, 'ball_1'));
    $this->assertSame([2, 1, 2], array_column($result, 'which_draw'));
    $this->assertSame(7, $result[200810041]['ball_0']);
    $this->assertSame(6, $result[200810041]['ball_6']);
  }

}
