<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_import\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_import\Api\Sto;
use Drupal\jpf_import\Cron\ImportDynamicData;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\Tests\jpf_utils\Unit\UltimateCronConstantsTrait;
use Drupal\Tests\UnitTestCase;
use Drupal\ultimate_cron\CronJobInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LogLevel;

#[CoversClass(ImportDynamicData::class)]
#[Group('Custom')]
#[TestDox('Import: ImportDynamicData unit')]
final class ImportDynamicDataTest extends UnitTestCase {

  use UltimateCronConstantsTrait;

  private ContainerBuilder $testContainer;
  private LoggerChannelInterface&Stub $loggerChannel;
  private EntityStorageInterface&Stub $cronStorage;
  private string $tempDirectory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    self::defineUltimateCronConstants();

    // A test may replace the logger channel stub with a mock.
    $this->loggerChannel = $this->createStub(LoggerChannelInterface::class);
    $logger_factory = $this->createStub(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturnCallback(fn (): LoggerChannelInterface => $this->loggerChannel);

    $this->cronStorage = $this->createStub(EntityStorageInterface::class);
    $entity_type_manager = $this->createStub(EntityTypeManagerInterface::class);
    $entity_type_manager->method('getStorage')->willReturnMap([
      ['ultimate_cron_job', $this->cronStorage],
    ]);

    $this->testContainer = new ContainerBuilder();
    $this->testContainer->set('string_translation', $this->getStringTranslationStub());
    $this->testContainer->set('entity_type.manager', $entity_type_manager);
    $this->testContainer->set('date.formatter', $this->createStub(DateFormatterInterface::class));
    $this->testContainer->set('logger.factory', $logger_factory);

    $this->tempDirectory = sys_get_temp_dir() . '/' . uniqid('jpf_import_test_', TRUE);
    mkdir($this->tempDirectory);
    $file_system = $this->createStub(FileSystemInterface::class);
    $file_system->method('getTempDirectory')->willReturn($this->tempDirectory);
    $this->testContainer->set('file_system', $file_system);

    \Drupal::setContainer($this->testContainer);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    array_map(unlink(...), glob($this->tempDirectory . '/*') ?: []);
    rmdir($this->tempDirectory);

    parent::tearDown();
  }

  /**
   * Gets a temporary file path of the current version.
   *
   * @param string $extension
   *   The file extension.
   *
   * @return string
   *   The file path in the temporary directory.
   */
  private function tempFilePath(string $extension): string {
    return $this->tempDirectory . '/' . $this->currentVersion()->filename() . $extension;
  }

  /**
   * Mocks the latest cron log entry with the given end time.
   *
   * @param mixed $end_time
   *   The log entry end time.
   */
  private function mockLatestLogEntry(mixed $end_time): void {
    $log_entry = new \stdClass();
    $log_entry->end_time = $end_time;

    $cron_job = $this->createStub(CronJobInterface::class);
    $cron_job->method('loadLatestLogEntry')->willReturn($log_entry);
    $this->cronStorage->method('load')->willReturnMap([['import_dynamic_data', $cron_job]]);
  }

  /**
   * Registers services used by import(), with HTTP responses served by a mock.
   *
   * @param string $body
   *   The downloaded archive content.
   * @param bool $imported
   *   Whether the import is expected.
   * @param string|null $imported_content
   *   Collects the content of the imported CSV file.
   * @param int $new_draws
   *   The number of draws imported: the post import hook is only expected
   *   with new draws.
   *
   * @return \GuzzleHttp\Handler\MockHandler
   *   The HTTP mock handler.
   */
  private function setUpImportServices(string $body, bool $imported, ?string &$imported_content = NULL, int $new_draws = 1): MockHandler {
    $version = $this->currentVersion();
    $http_handler = new MockHandler([new Response(200, [], $body)]);
    $this->testContainer->set('http_client', new Client(['handler' => HandlerStack::create($http_handler)]));

    $import_calls = $imported
      ? $this->once()
      : $this->never();
    $database = $this->createMock(DatabaseInterface::class);
    $database->expects($import_calls)
      ->method('importCsvFile')
      ->with($version, $this->tempFilePath(Versions::FILE_EXTENSION))
      ->willReturnCallback(static function (Versions $version, string $file_path) use (&$imported_content, $new_draws): int {
        $imported_content = file_get_contents($file_path);

        return $new_draws;
      });
    $this->testContainer->set(Database::class, $database);

    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $hook_calls = $imported && $new_draws > 0
      ? $this->once()
      : $this->never();
    $module_handler->expects($hook_calls)
      ->method('invokeAll')
      ->with(ImportDynamicData::POST_IMPORT_HOOK, [$version]);
    $this->testContainer->set('module_handler', $module_handler);

    // The tokens cache tag is invalidated even on failure (last run date).
    $invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $invalidator->expects($this->once())
      ->method('invalidateTags')
      ->with(['custom_tokens']);
    $this->testContainer->set('cache_tags.invalidator', $invalidator);

    return $http_handler;
  }

  /**
   * Gets the current version, failing the test if none.
   *
   * @return \Drupal\jpf_store\Enum\Versions
   *   The current version.
   */
  private function currentVersion(): Versions {
    $version = Versions::currentVersion();
    $this->assertInstanceOf(Versions::class, $version);

    return $version;
  }

  #[Test]
  #[TestDox('lastRun() returns Unknown when cron entity is not found')]
  public function lastRunReturnsUnknownWhenCronEntityNotFound(): void {
    $this->cronStorage->method('load')->willReturnMap([['import_dynamic_data', NULL]]);

    $this->assertSame('Unknown', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() returns Never when log entry end_time is not numeric')]
  public function lastRunReturnsNeverWhenEndTimeIsNotNumeric(): void {
    $this->mockLatestLogEntry('not-a-number');

    $this->assertSame('Never', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() returns Never when log entry end_time is 0 (job never run)')]
  public function lastRunReturnsNeverWhenEndTimeIsZero(): void {
    $this->mockLatestLogEntry(0);
    $date_formatter = $this->createMock(DateFormatterInterface::class);
    $date_formatter->expects($this->never())->method('format');
    $this->testContainer->set('date.formatter', $date_formatter);

    $this->assertSame('Never', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() returns formatted date when log entry end_time is numeric')]
  public function lastRunReturnsFormattedDateWhenEndTimeIsNumeric(): void {
    $this->mockLatestLogEntry('1234567890');
    $date_formatter = $this->createMock(DateFormatterInterface::class);
    $date_formatter->expects($this->once())
      ->method('format')
      ->with(1234567890, 'long')
      ->willReturn('February 13, 2009');
    $this->testContainer->set('date.formatter', $date_formatter);

    $this->assertSame('February 13, 2009', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() logs error and returns Unknown on exception')]
  public function lastRunLogsErrorAndReturnsUnknownOnException(): void {
    $this->cronStorage->method('load')
      ->willThrowException(new \RuntimeException('Storage failure'));

    $logger_channel = $this->createMock(LoggerChannelInterface::class);
    $logger_channel->expects($this->once())
      ->method('log')
      ->with(
        LogLevel::ERROR,
        Error::DEFAULT_ERROR_MESSAGE,
        $this->callback(static fn (array $context): bool => $context['@message'] === 'Storage failure'),
      );
    $this->loggerChannel = $logger_channel;

    $this->assertSame('Unknown', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('import() throws when the archive cannot be opened, deletes it and still invalidates cache tags')]
  public function importThrowsWhenArchiveCannotBeOpened(): void {
    $version = $this->currentVersion();
    $http_handler = $this->setUpImportServices('not a zip archive', FALSE);

    try {
      ImportDynamicData::import($this->createStub(CronJobInterface::class));
      $this->fail('RuntimeException expected.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringStartsWith('Cannot open archive', $exception->getMessage());
    }

    $this->assertSame(Sto::buildDownloadUrl($version), (string) $http_handler->getLastRequest()?->getUri());
    $this->assertFileDoesNotExist($this->tempFilePath(Versions::ARCHIVE_EXTENSION));
  }

  #[Test]
  #[TestDox('import() extracts the CSV in the temporary directory, imports it, invokes the post import hook and deletes temporary files')]
  public function importExtractsImportsAndInvokesHook(): void {
    $version = $this->currentVersion();
    $versioned_csv_hash = md5_file($version->filePath());
    $csv_content = "date_de_tirage;boule_1\n04/11/2023;1\n";
    $zip_path = $this->tempDirectory . '/test.zip';

    $zip = new \ZipArchive();
    $zip->open($zip_path, \ZipArchive::CREATE);
    $zip->addFromString($version->filename() . Versions::FILE_EXTENSION, $csv_content);
    $zip->close();
    $imported_content = NULL;
    $this->setUpImportServices((string) file_get_contents($zip_path), TRUE, $imported_content);
    unlink($zip_path);

    ImportDynamicData::import($this->createStub(CronJobInterface::class));

    $this->assertSame($csv_content, $imported_content);
    $this->assertFileDoesNotExist($this->tempFilePath(Versions::ARCHIVE_EXTENSION));
    $this->assertFileDoesNotExist($this->tempFilePath(Versions::FILE_EXTENSION));
    // The versioned CSV is never modified by the cron.
    $this->assertSame($versioned_csv_hash, md5_file($version->filePath()));
  }

  #[Test]
  #[TestDox('import() does not invoke the post import hook when no new draw is imported')]
  public function importSkipsHookWithoutNewDraws(): void {
    $version = $this->currentVersion();
    $zip_path = $this->tempDirectory . '/test.zip';

    $zip = new \ZipArchive();
    $zip->open($zip_path, \ZipArchive::CREATE);
    $zip->addFromString($version->filename() . Versions::FILE_EXTENSION, "date_de_tirage;boule_1\n04/11/2023;1\n");
    $zip->close();
    $imported_content = NULL;
    $this->setUpImportServices((string) file_get_contents($zip_path), TRUE, $imported_content, 0);
    unlink($zip_path);

    ImportDynamicData::import($this->createStub(CronJobInterface::class));

    $this->assertNotNull($imported_content);
    $this->assertFileDoesNotExist($this->tempFilePath(Versions::FILE_EXTENSION));
  }

}
