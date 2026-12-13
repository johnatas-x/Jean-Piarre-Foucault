<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_import\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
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
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LogLevel;

#[CoversClass(ImportDynamicData::class)]
#[Group('Custom')]
#[TestDox('Import: ImportDynamicData unit')]
final class ImportDynamicDataTest extends UnitTestCase {

  use UltimateCronConstantsTrait;

  private ContainerBuilder $testContainer;
  private DateFormatterInterface&MockObject $dateFormatter;
  private LoggerChannelInterface&MockObject $loggerChannel;
  private EntityStorageInterface&MockObject $cronStorage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    self::defineUltimateCronConstants();

    $this->loggerChannel = $this->createMock(LoggerChannelInterface::class);
    $logger_factory = $this->createMock(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturn($this->loggerChannel);

    $this->dateFormatter = $this->createMock(DateFormatterInterface::class);

    $this->cronStorage = $this->createMock(EntityStorageInterface::class);
    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->method('getStorage')
      ->with('ultimate_cron_job')
      ->willReturn($this->cronStorage);

    $this->testContainer = new ContainerBuilder();
    $this->testContainer->set('string_translation', $this->getStringTranslationStub());
    $this->testContainer->set('entity_type.manager', $entity_type_manager);
    $this->testContainer->set('date.formatter', $this->dateFormatter);
    $this->testContainer->set('logger.factory', $logger_factory);
    \Drupal::setContainer($this->testContainer);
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

    $cron_job = $this->createMock(CronJobInterface::class);
    $cron_job->method('loadLatestLogEntry')->willReturn($log_entry);
    $this->cronStorage->method('load')->with('import_dynamic_data')->willReturn($cron_job);
  }

  /**
   * Registers services used by import(), with HTTP responses served by a mock.
   *
   * @param string $body
   *   The downloaded archive content.
   * @param bool $imported
   *   Whether the import and the post import hook are expected.
   *
   * @return \GuzzleHttp\Handler\MockHandler
   *   The HTTP mock handler.
   */
  private function setUpImportServices(string $body, bool $imported): MockHandler {
    $version = $this->currentVersion();
    $http_handler = new MockHandler([new Response(200, [], $body)]);
    $this->testContainer->set('http_client', new Client(['handler' => HandlerStack::create($http_handler)]));

    $database = $this->createMock(DatabaseInterface::class);
    $database->expects($imported ? $this->once() : $this->never())
      ->method('importCsvFile')
      ->with($version);
    $this->testContainer->set(Database::class, $database);

    $module_handler = $this->createMock(ModuleHandlerInterface::class);
    $module_handler->expects($imported ? $this->once() : $this->never())
      ->method('invokeAll')
      ->with(ImportDynamicData::POST_IMPORT_HOOK, [$version]);
    $this->testContainer->set('module_handler', $module_handler);

    // Cache tags are invalidated even on failure.
    $invalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $invalidator->expects($this->once())
      ->method('invalidateTags')
      ->with(['custom_tokens', 'homepage_data']);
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
    $this->cronStorage->method('load')->with('import_dynamic_data')->willReturn(NULL);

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
    $this->dateFormatter->expects($this->never())->method('format');

    $this->assertSame('Never', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() returns formatted date when log entry end_time is numeric')]
  public function lastRunReturnsFormattedDateWhenEndTimeIsNumeric(): void {
    $this->mockLatestLogEntry('1234567890');
    $this->dateFormatter->method('format')
      ->with(1234567890, 'long')
      ->willReturn('February 13, 2009');

    $this->assertSame('February 13, 2009', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('lastRun() logs error and returns Unknown on exception')]
  public function lastRunLogsErrorAndReturnsUnknownOnException(): void {
    $this->cronStorage->method('load')
      ->willThrowException(new \RuntimeException('Storage failure'));

    $this->loggerChannel->expects($this->once())
      ->method('log')
      ->with(
        LogLevel::ERROR,
        Error::DEFAULT_ERROR_MESSAGE,
        $this->callback(static fn (array $context): bool => $context['@message'] === 'Storage failure'),
      );

    $this->assertSame('Unknown', ImportDynamicData::lastRun());
  }

  #[Test]
  #[TestDox('import() throws when the archive cannot be opened, deletes it and still invalidates cache tags')]
  public function importThrowsWhenArchiveCannotBeOpened(): void {
    $version = $this->currentVersion();
    $this->assertFileDoesNotExist($version->archivePath());
    $http_handler = $this->setUpImportServices('not a zip archive', FALSE);

    try {
      ImportDynamicData::import($this->createMock(CronJobInterface::class));
      $this->fail('RuntimeException expected.');
    }
    catch (\RuntimeException $exception) {
      $this->assertStringStartsWith('Cannot open archive', $exception->getMessage());
    }

    $this->assertSame(Sto::buildDownloadUrl($version), (string) $http_handler->getLastRequest()?->getUri());
    $this->assertFileDoesNotExist($version->archivePath());
  }

  #[Test]
  #[TestDox('import() extracts the CSV, imports it, invokes the post import hook and deletes the archive')]
  public function importExtractsImportsAndInvokesHook(): void {
    $version = $this->currentVersion();
    $this->assertFileDoesNotExist($version->archivePath());

    // The archive holds the current CSV content: extraction leaves it as is.
    $csv_content = (string) file_get_contents($version->filePath());
    $zip_path = (string) tempnam(sys_get_temp_dir(), 'jpf_zip_test_');

    try {
      $zip = new \ZipArchive();
      $zip->open($zip_path, \ZipArchive::OVERWRITE);
      $zip->addFromString($version->filename() . Versions::FILE_EXTENSION, $csv_content);
      $zip->close();
      $this->setUpImportServices((string) file_get_contents($zip_path), TRUE);

      ImportDynamicData::import($this->createMock(CronJobInterface::class));
    }
    finally {
      unlink($zip_path);
    }

    $this->assertFileDoesNotExist($version->archivePath());
    $this->assertSame($csv_content, file_get_contents($version->filePath()));
  }

}
