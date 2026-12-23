<?php

declare(strict_types=1);

namespace Drupal\jpf_import\Cron;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Utility\Error;
use Drupal\jpf_import\Api\Sto;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\ultimate_cron\CronJobInterface;

/**
 * Import cron job of the FDJ draws (ultimate_cron callback).
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class ImportDynamicData {

  /**
   * Hook invoked after a successful import of new draws.
   */
  public const string POST_IMPORT_HOOK = 'jpf_import_data_imported';

  /**
   * The cron ID.
   */
  private const string CRON_ID = 'import_dynamic_data';

  /**
   * Imports the new draws of the current version (cron callback).
   *
   * The archive is downloaded and extracted in the temporary directory: the
   * versioned CSV is only updated by the "Update data" GitHub workflow. The
   * post-import hook (stats) only runs when new draws are imported.
   *
   * @param \Drupal\ultimate_cron\CronJobInterface $job
   *   The cron job entity.
   *
   * @throws \GuzzleHttp\Exception\GuzzleException
   *   Download error (network, HTTP error status).
   * @throws \RuntimeException
   *   Archive that cannot be opened or extracted.
   * @throws \Throwable
   *   CSV import error (Database::importCsvFile()) or post-import hook error.
   * @throws \Uri\InvalidUriException
   *   Invalid download URL (Sto::buildDownloadUrl()).
   *
   * @SuppressWarnings("PHPMD.UnusedFormalParameter")
   */
  public static function import(CronJobInterface $job): void {
    $current_version = Versions::currentVersion();

    if (!$current_version instanceof Versions) {
      return;
    }

    $temp_directory = \Drupal::service('file_system')->getTempDirectory() . '/';
    $archive_path = $temp_directory . $current_version->filename() . Versions::ARCHIVE_EXTENSION;
    $csv_path = $temp_directory . $current_version->filename() . Versions::FILE_EXTENSION;

    try {
      // Download archive (Guzzle throws on HTTP errors).
      \Drupal::httpClient()->get(
        Sto::buildDownloadUrl($current_version),
        [
          'sink' => $archive_path,
        ],
      );

      self::extractCsv($current_version, $archive_path, $temp_directory);

      if (\Drupal::service(Database::class)->importCsvFile($current_version, $csv_path) > 0) {
        \Drupal::moduleHandler()->invokeAll(self::POST_IMPORT_HOOK, [$current_version]);
      }
    }
    finally {
      [$archive_path, $csv_path]
        |> (static fn (array $paths): array => array_filter($paths, file_exists(...)))
        |> (static fn (array $paths): array => array_map(unlink(...), $paths));

      // The last run date (versions:last_update token) changes on each run.
      Cache::invalidateTags(['custom_tokens']);
    }
  }

  /**
   * Gets the end date of the last run of the import cron job.
   *
   * @return string
   *   The date with long format.
   */
  #[\NoDiscard]
  public static function lastRun(): string {
    try {
      $ultimate_cron_entity = \Drupal::entityTypeManager()
        ->getStorage('ultimate_cron_job')
        ->load(self::CRON_ID);

      if (!$ultimate_cron_entity instanceof CronJobInterface) {
        return t('Unknown')->render();
      }

      $log_entry = $ultimate_cron_entity->loadLatestLogEntry();

      return is_numeric($log_entry->end_time) && (float) $log_entry->end_time > 0
        ? \Drupal::service('date.formatter')->format((int) $log_entry->end_time, 'long')
        : t('Never')->render();
    }
    catch (\Throwable $exception) {
      Error::logException(\Drupal::logger('jpf_import'), $exception);

      return t('Unknown')->render();
    }
  }

  /**
   * Extracts the CSV file of the given version from the downloaded archive.
   *
   * @param \Drupal\jpf_store\Enum\Versions $version
   *   The version.
   * @param string $archive_path
   *   The archive path.
   * @param string $directory
   *   The extraction directory.
   *
   * @throws \RuntimeException
   *   Archive that cannot be opened or extracted.
   */
  private static function extractCsv(Versions $version, string $archive_path, string $directory): void {
    $zip = new \ZipArchive();
    $open = $zip->open($archive_path, \ZipArchive::RDONLY);

    if ($open !== TRUE) {
      throw new \RuntimeException(sprintf('Cannot open archive %s (error %d).', $archive_path, $open));
    }

    $extracted = $zip->extractTo(
      $directory,
      [$version->filename() . Versions::FILE_EXTENSION],
    );
    $zip->close();

    if (!$extracted) {
      throw new \RuntimeException(sprintf('Cannot extract CSV from archive %s.', $archive_path));
    }
  }

}
