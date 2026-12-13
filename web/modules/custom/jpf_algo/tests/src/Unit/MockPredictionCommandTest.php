<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\Insert;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_algo\Command\MockPredictionCommand;
use Drupal\jpf_algo\Drush\Commands\MockPredictionCommand as DrushMockPredictionCommand;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(MockPredictionCommand::class)]
#[CoversClass(DrushMockPredictionCommand::class)]
#[Group('Custom')]
#[TestDox('Algo: MockPredictionCommand unit')]
final class MockPredictionCommandTest extends UnitTestCase {

  private MockPredictionCommand $command;
  private DatabaseInterface&MockObject $jpfDatabase;
  private Connection&MockObject $databaseConnection;
  private CacheTagsInvalidatorInterface&MockObject $cacheTagsInvalidator;

  /**
   * Fields of the inserted predictions.
   *
   * @var list<array<string, int|string|null>>
   */
  private array $insertedFields = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->cacheTagsInvalidator = $this->createMock(CacheTagsInvalidatorInterface::class);
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('cache_tags.invalidator', $this->cacheTagsInvalidator);
    \Drupal::setContainer($container);

    $this->jpfDatabase = $this->createMock(DatabaseInterface::class);
    $this->databaseConnection = $this->createMock(Connection::class);

    $this->command = new MockPredictionCommand(
      $this->jpfDatabase,
      $this->databaseConnection,
    );
  }

  /**
   * Builds an InputInterface mock returning the given type argument.
   *
   * @param string|null $type
   *   The type argument.
   *
   * @return \Symfony\Component\Console\Input\InputInterface
   *   The input mock.
   */
  private function buildInput(?string $type): InputInterface {
    $input = $this->createMock(InputInterface::class);
    $input->method('getArgument')->with('type')->willReturn($type);

    return $input;
  }

  /**
   * Builds an OutputInterface mock expecting a single given message.
   *
   * @param string $message
   *   The expected message.
   *
   * @return \Symfony\Component\Console\Output\OutputInterface
   *   The output mock.
   */
  private function buildOutputExpecting(string $message): OutputInterface {
    $output = $this->createMock(OutputInterface::class);
    $output->expects($this->once())
      ->method('writeln')
      ->with($message);

    return $output;
  }

  /**
   * Expects the given number of prediction inserts, capturing their fields.
   *
   * @param int $times
   *   The number of inserts.
   */
  private function expectDbInsert(int $times): void {
    $insert = $this->createMock(Insert::class);
    $insert->method('fields')->willReturnCallback(function (array $fields) use ($insert): Insert {
      $this->insertedFields[] = $fields;

      return $insert;
    });
    $insert->expects($this->exactly($times))->method('execute');

    $this->databaseConnection
      ->expects($this->exactly($times))
      ->method('insert')
      ->with(Prediction::LOTTO_PREDICT_TABLE)
      ->willReturn($insert);
  }

  /**
   * Asserts the inserted predictions are valid and linked to given draws.
   *
   * @param list<int> $draw_ids
   *   Expected draw ID of each inserted prediction.
   */
  private function assertInsertedPredictions(array $draw_ids): void {
    $version = Versions::currentVersion();
    $this->assertInstanceOf(Versions::class, $version);
    $this->assertSame($draw_ids, array_column($this->insertedFields, 'draw_id'));

    foreach ($this->insertedFields as $fields) {
      $this->assertSame($version->value, $fields['version']);
      $this->assertGreaterThanOrEqual(Balls::LUCKY_MIN, $fields[Balls::Lucky->columnName()]);
      $this->assertLessThanOrEqual(Balls::LUCKY_MAX, $fields[Balls::Lucky->columnName()]);

      $balls = array_values(array_intersect_key($fields, array_flip(Balls::classicBallsColumn())));
      $this->assertCount($version->drawnBalls(), array_unique($balls));

      foreach ($balls as $ball) {
        $this->assertGreaterThanOrEqual(Balls::BALL_MIN, $ball);
        $this->assertLessThanOrEqual(Balls::BALL_MAX, $ball);
      }
    }
  }

  #[Test]
  #[TestDox('Drush subclass repeats the dr command name and aliases')]
  public function drushSubclassRepeatsCommandDefinition(): void {
    $drush_command = new DrushMockPredictionCommand($this->jpfDatabase, $this->databaseConnection);

    $this->assertInstanceOf(MockPredictionCommand::class, $drush_command);
    $this->assertSame($this->command->getName(), $drush_command->getName());
    $this->assertSame($this->command->getAliases(), $drush_command->getAliases());
    $this->assertSame($this->command->getDescription(), $drush_command->getDescription());
  }

  #[Test]
  #[TestDox('NAME constant equals mock-prediction')]
  public function nameConstantEqualsMockPrediction(): void {
    $this->assertSame('mock-prediction', MockPredictionCommand::NAME);
  }

  #[Test]
  #[TestDox('execute() with invalid type writes error and returns failure')]
  public function executeWithInvalidTypeWritesErrorAndReturnsFailure(): void {
    $this->databaseConnection->expects($this->never())->method('insert');
    $output = $this->buildOutputExpecting('Invalid type. Please use one of these allowed types: last, next, both.');

    $result = $this->command->execute($this->buildInput('invalid'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with null type returns failure')]
  public function executeWithNullTypeReturnsFailure(): void {
    $this->databaseConnection->expects($this->never())->method('insert');

    $result = $this->command->execute($this->buildInput(NULL), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with type next inserts one prediction linked to the upcoming draw')]
  public function executeWithTypeNextInsertsPredictionLinkedToUpcomingDraw(): void {
    $this->jpfDatabase->expects($this->once())
      ->method('getLastRecordId')
      ->willReturn(42);
    $this->expectDbInsert(1);

    $result = $this->command->execute($this->buildInput('next'), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertInsertedPredictions([43]);
  }

  #[Test]
  #[TestDox('execute() with type last inserts one prediction linked to the last draw')]
  public function executeWithTypeLastInsertsPredictionLinkedToLastDraw(): void {
    $this->jpfDatabase->expects($this->once())
      ->method('getLastRecordId')
      ->willReturn(42);
    $this->expectDbInsert(1);

    $result = $this->command->execute($this->buildInput('last'), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertInsertedPredictions([42]);
  }

  #[Test]
  #[TestDox('execute() with type both inserts last then next predictions')]
  public function executeWithTypeBothInsertsLastThenNextPredictions(): void {
    $this->jpfDatabase->expects($this->once())
      ->method('getLastRecordId')
      ->willReturn(7);
    $this->expectDbInsert(2);

    $result = $this->command->execute($this->buildInput('both'), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertInsertedPredictions([7, 8]);
  }

  #[Test]
  #[TestDox('execute() without any draw writes error and returns failure')]
  public function executeWithoutDrawWritesErrorAndReturnsFailure(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(NULL);
    $this->databaseConnection->expects($this->never())->method('insert');
    $output = $this->buildOutputExpecting('No draw in database.');

    $result = $this->command->execute($this->buildInput('next'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() on success writes a confirmation message and invalidates homepage_data cache tag')]
  public function executeOnSuccessWritesMessageAndInvalidatesCacheTag(): void {
    $this->jpfDatabase->method('getLastRecordId')->willReturn(42);
    $this->expectDbInsert(1);
    $this->cacheTagsInvalidator->expects($this->once())
      ->method('invalidateTags')
      ->with(['homepage_data']);
    $output = $this->buildOutputExpecting('Next prediction(s) successfully mocked.');

    $this->command->execute($this->buildInput('next'), $output);
  }

}
