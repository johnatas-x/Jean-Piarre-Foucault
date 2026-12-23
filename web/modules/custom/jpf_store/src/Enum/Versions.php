<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Enum;

use Drupal\Component\Datetime\DateTimePlus;
use Drupal\jpf_utils\Enum\Days;
use Drupal\jpf_utils\Traits\EnumToArrayTrait;

/**
 * Existing versions of lotto files.
 *
 * @mago-expect lint:kan-defect
 */
enum Versions: string {

  use EnumToArrayTrait;

  case First = 'v1';
  case Second = 'v2';
  case Third = 'v3';
  case Fourth = 'v4';
  case Fifth = 'v5';

  /**
   * Files extension.
   */
  public const string FILE_EXTENSION = '.csv';

  /**
   * Archives extension.
   */
  public const string ARCHIVE_EXTENSION = '.zip';

  /**
   * Define module path to avoid using the 'extension.list.module' service.
   */
  private const string MODULE_PATH = 'modules/custom/jpf_store';

  /**
   * Gets the current version, depending on the current date.
   *
   * @return self|null
   *   The version.
   */
  #[\NoDiscard]
  public static function currentVersion(): ?self {
    $today = DateTimePlus::createFromFormat(
      'U',
      (string) time(),
    )->format('Ymd');

    return array_find(
      self::cases(),
      static fn (self $version): bool => (
        $version->begin() <= $today
        && ($version->end() === '' || $version->end() >= $today)
      ),
    );
  }

  /**
   * Gets the filename of the version.
   *
   * @return string
   *   The filename of the version.
   */
  public function filename(): string {
    return match ($this) {
      self::First => 'loto',
      self::Second => 'nouveau_loto',
      self::Third => 'loto2017',
      self::Fourth => 'loto_201902',
      self::Fifth => 'loto_201911',
    };
  }

  /**
   * Gets the first day of the version.
   *
   * @return string
   *   The first day of the version.
   */
  public function begin(): string {
    return match ($this) {
      self::First => '19760519',
      self::Second => '20081006',
      self::Third => '20170306',
      self::Fourth => '20190227',
      self::Fifth => '20191106',
    };
  }

  /**
   * Gets the last day of the version.
   *
   * @return string
   *   The last day of the version.
   */
  public function end(): string {
    return match ($this) {
      self::First => '20081004',
      self::Second => '20170304',
      self::Third => '20190225',
      self::Fourth => '20191102',
      self::Fifth => '',
    };
  }

  /**
   * Gets the folder path of the version.
   *
   * @return string
   *   The path of directory.
   */
  public function versionPath(): string {
    return DRUPAL_ROOT . '/' . self::MODULE_PATH . "/assets/doc/$this->value/";
  }

  /**
   * Gets the CSV file path of the version.
   *
   * @return string
   *   The path of CSV file.
   */
  public function filePath(): string {
    return $this->versionPath() . $this->filename() . self::FILE_EXTENSION;
  }

  /**
   * Gets the date format of the CSV file (depends on the version).
   *
   * @return string
   *   The date format.
   */
  public function dateFormat(): string {
    return match ($this) {
      self::First => 'Ymd',
      default => 'd/m/Y',
    };
  }

  /**
   * Gets the Days method reading the CSV day (depends on the version).
   *
   * @return string
   *   The day method.
   */
  public function dayMethod(): string {
    return match ($this) {
      self::First => 'uppercaseDayCode',
      default => 'uppercaseFrenchLabel',
    };
  }

  /**
   * Gets the letter identifier of the version in the API token.
   *
   * @return string
   *   The letter.
   */
  public function letterIdentifier(): string {
    return match ($this) {
      self::First => 'l',
      self::Second => 'm',
      self::Third => 'n',
      self::Fourth => 'o',
      self::Fifth => 'p',
    };
  }

  /**
   * Gets the number of balls drawn.
   *
   * @return int
   *   The number of balls drawn.
   */
  public function drawnBalls(): int {
    return match ($this) {
      self::First => 6,
      default => 5,
    };
  }

  /**
   * Gets the week days of the draws (deduced from the draws data).
   *
   * Version v1 had irregular days at first (Wednesday only, some Thursdays
   * until 1983, one Friday): its Wednesday + Saturday rhythm is the one from
   * 1984 on.
   *
   * @return list<\Drupal\jpf_utils\Enum\Days>
   *   The draw days.
   */
  public function drawDays(): array {
    return match ($this) {
      self::First => [Days::Wednesday, Days::Saturday],
      default => [Days::Monday, Days::Wednesday, Days::Saturday],
    };
  }

  /**
   * Gets the first day of the version, human-readable.
   *
   * @return string
   *   The date.
   */
  public function humanReadableBeginDate(): string {
    return \Drupal::service('date.formatter')
      ->format(
        DateTimePlus::createFromFormat(
          'Ymd',
          $this->begin(),
        )->getTimestamp(),
        'custom_long_day',
      );
  }

}
