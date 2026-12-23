<?php

declare(strict_types=1);

namespace Scripts;

use Composer\Package\Locker;
use Composer\Script\Event;
use Composer\Util\Filesystem;

/**
 * Handles Composer event hooks.
 */
class ComposerScripts {

  /**
   * Unneeded Chart.js library paths (relative to the project root).
   */
  private const array CHARTJS_UNNEEDED_PATHS = [
    'web/libraries/chart.js/auto',
    'web/libraries/chart.js/helpers',
    'web/libraries/chart.js/types',
    'web/libraries/chart.js/dist/chunks',
    'web/libraries/chart.js/dist/docs',
    'web/libraries/chart.js/dist/controllers',
    'web/libraries/chart.js/dist/core',
    'web/libraries/chart.js/dist/elements',
    'web/libraries/chart.js/dist/helpers',
    'web/libraries/chart.js/dist/platform',
    'web/libraries/chart.js/dist/plugins',
    'web/libraries/chart.js/dist/scales',
    'web/libraries/chart.js/dist/types',
    'web/libraries/chart.js/README.md',
    'web/libraries/chart.js/LICENSE.md',
    'web/libraries/chart.js/package.json',
    'web/libraries/chart.js/dist/helpers.esm.js',
    'web/libraries/chart.js/dist/helpers.mjs',
    'web/libraries/chart.js/dist/chart.mjs',
    'web/libraries/chart.js/dist/chart.esm.js',
    'web/libraries/chart.js/dist/chart.cjs',
    'web/libraries/chart.js/dist/chart.cjs.map',
    'web/libraries/chart.js/dist/helpers.js',
    'web/libraries/chart.js/dist/helpers.js.map',
    'web/libraries/chart.js/dist/helpers.cjs',
    'web/libraries/chart.js/dist/helpers.cjs.map',
    'web/libraries/chart.js/dist/index.d.ts',
    'web/libraries/chart.js/dist/index.umd.d.ts',
    'web/libraries/chart.js/dist/types.d.ts',
    'web/libraries/chartjs-adapter-date-fns/README.md',
    'web/libraries/chartjs-adapter-date-fns/LICENSE.md',
    'web/libraries/chartjs-adapter-date-fns/package.json',
    'web/libraries/chartjs-adapter-date-fns/dist/chartjs-adapter-date-fns.esm.js',
    'web/libraries/chartjs-plugin-annotation/types',
    'web/libraries/chartjs-plugin-annotation/README.md',
    'web/libraries/chartjs-plugin-annotation/LICENSE.md',
    'web/libraries/chartjs-plugin-annotation/package.json',
    'web/libraries/chartjs-plugin-annotation/dist/chartjs-plugin-annotation.cjs',
    'web/libraries/chartjs-plugin-annotation/dist/chartjs-plugin-annotation.esm.js',
    'web/libraries/chartjs-plugin-datalabels/types',
    'web/libraries/chartjs-plugin-datalabels/README.md',
    'web/libraries/chartjs-plugin-datalabels/LICENSE.md',
    'web/libraries/chartjs-plugin-datalabels/package.json',
    'web/libraries/chartjs-plugin-datalabels/bower.json',
    'web/libraries/kurkle--color',
  ];

  /**
   * Packages excluded from vendor hardening.
   */
  private const array HARDENING_EXCLUDED = [
    'drupal/core',
  ];

  /**
   * Directories to remove via vendor hardening.
   */
  private const array HARDENING_DIRS = [
    'examples',
    'test',
    'tests',
    '.github',
    '.gitlab',
    '.circleci',
    '.tugboat',
    '.ddev',
    'doc',
    'docs',
    'Docs',
  ];

  /**
   * The vendor hardening key of the "extra" section of composer.json.
   */
  private const string HARDENING_KEY = 'drupal-core-vendor-hardening';

  /**
   * Removes unneeded Chart.js library files (cross-platform, idempotent).
   */
  public static function cleanChartJs(Event $event): void {
    $project_root = dirname($event->getComposer()->getConfig()->get('vendor-dir'));
    $filesystem = new Filesystem();
    $counter = 0;

    foreach (self::CHARTJS_UNNEEDED_PATHS as $path) {
      if (!file_exists($project_root . '/' . $path)) {
        continue;
      }

      $filesystem->remove($project_root . '/' . $path);
      $counter++;
    }

    $event->getIO()->write("<info>Chart.js cleanup: $counter path(s) removed</info>");
  }

  /**
   * Backfills vendor hardening entries for all installed packages.
   *
   * Idempotent: existing entries are kept (order and special values such as
   * FALSE), only the missing directories are appended. The content hash of
   * composer.lock is refreshed, so the lock file is never left stale.
   *
   * @throws \JsonException
   * @throws \RuntimeException
   */
  public static function backfillVendorHardening(Event $event): void {
    $vendor_dir = $event->getComposer()->getConfig()->get('vendor-dir');
    $project_root = dirname($vendor_dir);
    $composer_json_path = $project_root . '/composer.json';
    // Objects (not arrays) keep the empty objects of composer.json.
    $composer_json = json_decode(self::readFile($composer_json_path), FALSE, 512, JSON_THROW_ON_ERROR);
    $hardening = (array) ($composer_json->extra->{self::HARDENING_KEY} ?? []);
    $updated = self::collectHardening($vendor_dir, $hardening);

    if ($updated === []) {
      $event->getIO()->write('<info>Vendor hardening is already up to date.</info>');

      return;
    }

    foreach ($updated as $package_name) {
      $event->getIO()->write("<info>Updated vendor hardening for $package_name</info>");
    }

    ksort($hardening);
    $composer_json->extra->{self::HARDENING_KEY} = (object) $hardening;
    $contents =
      json_encode(
        $composer_json,
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
      ) . "\n";

    self::writeFile($composer_json_path, $contents);
    self::refreshLockHash($project_root . '/composer.lock', $contents);
    $event->getIO()->write('<info>composer.json and composer.lock content hash updated.</info>');
  }

  /**
   * Adds the missing hardening directories of the installed packages.
   *
   * @param string $vendor_dir
   *   The vendor directory.
   * @param array<string, list<string>|false> $hardening
   *   The vendor hardening configuration, updated in place.
   *
   * @return list<string>
   *   The names of the updated packages.
   *
   * @throws \JsonException
   * @throws \RuntimeException
   */
  private static function collectHardening(string $vendor_dir, array &$hardening): array {
    $installed = json_decode(self::readFile($vendor_dir . '/composer/installed.json'), TRUE, 512, JSON_THROW_ON_ERROR);
    $updated = [];

    foreach ($installed['packages'] as $package) {
      $name = $package['name'];
      $existing_dirs = $hardening[$name] ?? [];
      $install_path = realpath($vendor_dir . '/composer/' . ($package['install-path'] ?? ''));

      // FALSE means "do not clean": keep special entries untouched.
      if (
        !is_array($existing_dirs)
        || in_array($name, self::HARDENING_EXCLUDED, TRUE)
        || $install_path === FALSE
        || !is_dir($install_path)
      ) {
        continue;
      }

      $missing_dirs = array_values(array_diff(self::findHardeningDirs($install_path), $existing_dirs));

      if ($missing_dirs === []) {
        continue;
      }

      $hardening[$name] = [...$existing_dirs, ...$missing_dirs];
      $updated[] = $name;
    }

    return $updated;
  }

  /**
   * Refreshes the content hash of composer.lock.
   *
   * @param string $lock_path
   *   The path of composer.lock.
   * @param string $composer_json
   *   The contents of composer.json.
   *
   * @throws \RuntimeException
   *
   * @SuppressWarnings("PHPMD.StaticAccess")
   */
  private static function refreshLockHash(string $lock_path, string $composer_json): void {
    if (!file_exists($lock_path)) {
      return;
    }

    $lock = preg_replace(
      '/"content-hash": "[0-9a-f]+"/',
      '"content-hash": "' . Locker::getContentHash($composer_json) . '"',
      self::readFile($lock_path),
      1,
    );

    if ($lock === NULL) {
      throw new \RuntimeException('Unable to refresh the content hash of composer.lock.');
    }

    self::writeFile($lock_path, $lock);
  }

  /**
   * Finds directories that should be hardened in a package.
   *
   * @param string $package_path
   *   The install path of the package.
   *
   * @return list<string>
   *   The directories to remove, relative to the package.
   */
  private static function findHardeningDirs(string $package_path): array {
    return array_values(
      array_filter(self::HARDENING_DIRS, static fn (string $dir): bool => is_dir($package_path . '/' . $dir)),
    );
  }

  /**
   * Reads a file.
   *
   * @param string $path
   *   The path of the file.
   *
   * @return string
   *   The contents of the file.
   *
   * @throws \RuntimeException
   */
  private static function readFile(string $path): string {
    $contents = file_get_contents($path);

    if ($contents === FALSE) {
      throw new \RuntimeException("Unable to read $path.");
    }

    return $contents;
  }

  /**
   * Writes a file.
   *
   * @param string $path
   *   The path of the file.
   * @param string $contents
   *   The contents of the file.
   *
   * @throws \RuntimeException
   */
  private static function writeFile(string $path, string $contents): void {
    if (file_put_contents($path, $contents) === FALSE) {
      throw new \RuntimeException("Unable to write $path.");
    }
  }

}
