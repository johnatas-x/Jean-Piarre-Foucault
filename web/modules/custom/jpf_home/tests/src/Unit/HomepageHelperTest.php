<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_home\Unit;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Utility\Error;
use Drupal\jpf_home\Services\HomepageHelper;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\jpf_store\Entity\BallEntityBase;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LogLevel;

#[CoversClass(HomepageHelper::class)]
#[Group('Custom')]
#[TestDox('Home: HomepageHelper unit')]
final class HomepageHelperTest extends UnitTestCase {

  // Stubs by default: a test replaces the ones it sets expectations on with
  // mocks, before the helper is built.
  private DatabaseInterface&Stub $jpfDatabase;
  private EntityTypeManagerInterface&Stub $entityTypeManager;
  private LoggerChannelFactoryInterface&Stub $loggerFactory;

  /**
   * Entity types known by the entity type manager.
   *
   * @var list<string>
   */
  private array $definedEntityTypes = ['draw', 'prediction'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->jpfDatabase = $this->createStub(DatabaseInterface::class);
    $this->entityTypeManager = $this->createStub(EntityTypeManagerInterface::class);
    $this->entityTypeManager->method('hasDefinition')
      ->willReturnCallback($this->hasDefinition(...));
    $this->loggerFactory = $this->createStub(LoggerChannelFactoryInterface::class);
  }

  /**
   * Checks whether an entity type is known by the entity type manager.
   *
   * @param string $entity_type
   *   The entity type ID.
   *
   * @return bool
   *   TRUE if the entity type is defined.
   */
  private function hasDefinition(string $entity_type): bool {
    return in_array($entity_type, $this->definedEntityTypes, TRUE);
  }

  /**
   * Replaces the entity type manager stub with a mock.
   *
   * @return \Drupal\Core\Entity\EntityTypeManagerInterface&\PHPUnit\Framework\MockObject\MockObject
   *   The entity type manager mock, knowing the defined entity types.
   */
  private function mockEntityTypeManager(): EntityTypeManagerInterface&MockObject {
    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->method('hasDefinition')
      ->willReturnCallback($this->hasDefinition(...));
    $this->entityTypeManager = $entity_type_manager;

    return $entity_type_manager;
  }

  /**
   * Builds the helper with the current test doubles.
   *
   * @return \Drupal\jpf_home\Services\HomepageHelper
   *   The helper.
   */
  private function helper(): HomepageHelper {
    return new HomepageHelper(
      $this->jpfDatabase,
      $this->entityTypeManager,
      $this->loggerFactory,
    );
  }

  /**
   * Expects the jpf_home logger to log the given exception class once.
   *
   * @param class-string<\Throwable> $exception_class
   *   The expected exception class.
   */
  private function expectLoggedException(string $exception_class): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())
      ->method('log')
      ->with(
        LogLevel::ERROR,
        Error::DEFAULT_ERROR_MESSAGE,
        $this->callback(static fn (array $context): bool => $context['%type'] === $exception_class),
      );
    $this->loggerFactory->method('get')->willReturnMap([['jpf_home', $logger]]);
  }

  /**
   * Builds a BallEntityBase stub returning the given balls and lucky number.
   *
   * @param list<int|null> $balls
   *   Ball numbers.
   * @param int|null $lucky
   *   Lucky ball number.
   *
   * @return \Drupal\jpf_store\Entity\BallEntityBase
   *   The entity stub.
   */
  private function buildEntityStub(array $balls, ?int $lucky): BallEntityBase {
    $entity = $this->createStub(BallEntityBase::class);
    $entity->method('balls')->willReturn($balls);
    $entity->method('lucky')->willReturn($lucky);
    return $entity;
  }

  /**
   * Configures entityTypeManager to return a storage stub for the given entity type.
   *
   * @param string $entity_type
   *   The entity type ID.
   * @param array<object> $entities
   *   Entities returned by loadByProperties.
   *
   * @return \Drupal\Core\Entity\EntityStorageInterface
   *   The storage stub.
   */
  private function stubStorage(string $entity_type, array $entities): EntityStorageInterface {
    $storage = $this->createStub(EntityStorageInterface::class);
    $storage->method('loadByProperties')->willReturn($entities);
    $this->entityTypeManager->method('getStorage')->willReturnMap([[$entity_type, $storage]]);
    return $storage;
  }

  #[Test]
  #[TestDox('getLastData() returns balls and lucky from the loaded entity')]
  public function getLastDataReturnsBallsAndLuckyFromLoadedEntity(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(10);
    $entity = $this->buildEntityStub([5, 12, 23, 34, 45], 7);
    $this->stubStorage('draw', [$entity]);

    $result = $this->helper()->getLastData('draw');

    $this->assertSame([5, 12, 23, 34, 45], $result['balls']);
    $this->assertSame(7, $result['lucky']);
  }

  #[Test]
  #[TestDox('getLastData() loads entity using the given property')]
  public function getLastDataLoadsEntityUsingGivenProperty(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(5);
    $entity = $this->buildEntityStub([1, 2, 3, 4, 5], 3);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->expects($this->once())
      ->method('loadByProperties')
      ->with(['draw_id' => 5])
      ->willReturn([$entity]);
    $this->entityTypeManager->method('getStorage')->willReturn($storage);

    (void) $this->helper()->getLastData('prediction', 'draw_id');
  }

  #[Test]
  #[TestDox('getLastData() returns empty data when no entity is found')]
  public function getLastDataReturnsEmptyDataWhenNoEntityFound(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(99);
    $this->stubStorage('draw', []);

    $result = $this->helper()->getLastData('draw');

    $this->assertSame([], $result['balls']);
    $this->assertNull($result['lucky']);
  }

  #[Test]
  #[TestDox('getLastData() caches lastRecordId across multiple calls')]
  public function getLastDataCachesLastRecordId(): void {
    $jpf_database = $this->createMock(DatabaseInterface::class);
    $jpf_database->expects($this->once())
      ->method('getLastRecordId')
      ->willReturn(3);
    $this->jpfDatabase = $jpf_database;

    $draw_storage = $this->createStub(EntityStorageInterface::class);
    $draw_storage->method('loadByProperties')->willReturn([]);
    $predict_storage = $this->createStub(EntityStorageInterface::class);
    $predict_storage->method('loadByProperties')->willReturn([]);

    $this->entityTypeManager->method('getStorage')
      ->willReturnCallback(static fn (string $type): EntityStorageInterface => match ($type) {
        'draw' => $draw_storage,
        'prediction' => $predict_storage,
      });

    $helper = $this->helper();
    (void) $helper->getLastData('draw');
    (void) $helper->getLastData('prediction', 'draw_id');
  }

  #[Test]
  #[TestDox('nextPrediction() loads entity with lastRecordId + 1 as draw_id')]
  public function nextPredictionLoadsEntityWithLastRecordIdPlusOne(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(10);

    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->expects($this->once())
      ->method('loadByProperties')
      ->with(['draw_id' => 11])
      ->willReturn([]);
    $this->entityTypeManager->method('getStorage')->willReturn($storage);

    (void) $this->helper()->nextPrediction();
  }

  #[Test]
  #[TestDox('nextPrediction() returns empty data when no entity is found')]
  public function nextPredictionReturnsEmptyDataWhenNoEntityFound(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(10);
    $this->stubStorage('prediction', []);

    $result = $this->helper()->nextPrediction();

    $this->assertSame([], $result['balls']);
    $this->assertNull($result['lucky']);
  }

  #[Test]
  #[TestDox('getLastData() logs error and returns empty on InvalidPluginDefinitionException')]
  public function getLastDataLogsErrorOnInvalidPluginDefinitionException(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(1);

    $this->expectLoggedException(InvalidPluginDefinitionException::class);

    $this->entityTypeManager->method('getStorage')
      ->willThrowException(new InvalidPluginDefinitionException('draw'));

    $result = $this->helper()->getLastData('draw');

    $this->assertSame([], $result['balls']);
    $this->assertNull($result['lucky']);
  }

  #[Test]
  #[TestDox('getLastData() logs error and returns empty on PluginNotFoundException')]
  public function getLastDataLogsErrorOnPluginNotFoundException(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(1);

    $this->expectLoggedException(PluginNotFoundException::class);

    $this->entityTypeManager->method('getStorage')
      ->willThrowException(new PluginNotFoundException('draw'));

    $result = $this->helper()->getLastData('draw');

    $this->assertSame([], $result['balls']);
    $this->assertNull($result['lucky']);
  }

  #[Test]
  #[TestDox('getLastData() returns empty data without loading when there is no draw')]
  public function getLastDataReturnsEmptyDataWithoutDraw(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(NULL);
    $this->mockEntityTypeManager()->expects($this->never())->method('getStorage');

    $result = $this->helper()->getLastData('draw');

    $this->assertSame(['balls' => [], 'lucky' => NULL], $result);
  }

  #[Test]
  #[TestDox('getLastData() returns empty data without loading when the entity type is not defined')]
  public function getLastDataReturnsEmptyDataWhenEntityTypeNotDefined(): void {
    $this->definedEntityTypes = ['draw'];
    $this->jpfDatabase->method('getLastRecordId')->willReturn(1);
    $this->mockEntityTypeManager()->expects($this->never())->method('getStorage');

    $result = $this->helper()->getLastData('prediction', 'draw_id');

    $this->assertSame(['balls' => [], 'lucky' => NULL], $result);
  }

}
