<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\Delete;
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
use PHPUnit\Framework\Attributes\DataProvider;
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
   * Draw IDs of the deleted predictions.
   *
   * @var list<int>
   */
  private array $deletedDrawIds = [];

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
   * The last draw record returned by the database mock.
   */
  private const array LAST_RECORD = [
    'id' => '42',
    'version' => 'v5',
    'ball_1' => '3',
    'ball_2' => '22',
    'ball_3' => '33',
    'ball_4' => '35',
    'ball_5' => '37',
    'ball_6' => NULL,
    'ball_0' => '6',
  ];

  /**
   * Builds an InputInterface mock returning the given type and options.
   *
   * @param string|null $type
   *   The type argument.
   * @param string $matches
   *   The matches option.
   * @param string $lucky
   *   The lucky option.
   *
   * @return \Symfony\Component\Console\Input\InputInterface
   *   The input mock.
   */
  private function buildInput(?string $type, string $matches = '0', string $lucky = '0'): InputInterface {
    $input = $this->createMock(InputInterface::class);
    $input->method('getArgument')->with('type')->willReturn($type);
    $input->method('getOption')->willReturnMap([
      ['matches', $matches],
      ['lucky', $lucky],
    ]);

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
   * Expects the given number of prediction replacements, capturing them.
   *
   * Each replacement deletes the predictions of the draw, then inserts one.
   *
   * @param int $times
   *   The number of replacements.
   */
  private function expectDbReplace(int $times): void {
    $delete = $this->createMock(Delete::class);
    $delete->expects($this->exactly($times))
      ->method('condition')
      ->willReturnCallback(function (string $field, int $value) use ($delete): Delete {
        $this->assertSame('draw_id', $field);
        $this->deletedDrawIds[] = $value;

        return $delete;
      });
    $delete->expects($this->exactly($times))->method('execute');

    $insert = $this->createMock(Insert::class);
    $insert->method('fields')->willReturnCallback(function (array $fields) use ($insert): Insert {
      $this->insertedFields[] = $fields;

      return $insert;
    });
    $insert->expects($this->exactly($times))->method('execute');

    $this->databaseConnection->expects($this->exactly($times))
      ->method('delete')
      ->with(Prediction::LOTTO_PREDICT_TABLE)
      ->willReturn($delete);
    $this->databaseConnection->expects($this->exactly($times))
      ->method('insert')
      ->with(Prediction::LOTTO_PREDICT_TABLE)
      ->willReturn($insert);
  }

  /**
   * Asserts the replaced predictions are valid and linked to given draws.
   *
   * @param list<int> $draw_ids
   *   Expected draw ID of each replaced prediction.
   */
  private function assertReplacedPredictions(array $draw_ids): void {
    $version = Versions::currentVersion();
    $this->assertInstanceOf(Versions::class, $version);
    $this->assertSame($draw_ids, $this->deletedDrawIds);
    $this->assertSame($draw_ids, array_column($this->insertedFields, 'draw_id'));

    foreach ($this->insertedFields as $fields) {
      $this->assertSame($version->value, $fields['version']);
      $this->assertGreaterThanOrEqual(Balls::LUCKY_MIN, $fields[Balls::Lucky->columnName()]);
      $this->assertLessThanOrEqual(Balls::LUCKY_MAX, $fields[Balls::Lucky->columnName()]);

      $balls = $this->classicBalls($fields);
      $this->assertCount($version->drawnBalls(), array_unique($balls));

      foreach ($balls as $ball) {
        $this->assertGreaterThanOrEqual(Balls::BALL_MIN, $ball);
        $this->assertLessThanOrEqual(Balls::BALL_MAX, $ball);
      }
    }
  }

  /**
   * Classic balls of inserted prediction fields.
   *
   * @param array<string, int|string|null> $fields
   *   The inserted fields.
   *
   * @return list<int|string|null>
   *   The classic balls.
   */
  private function classicBalls(array $fields): array {
    return array_values(array_intersect_key($fields, array_flip(Balls::classicBallsColumn())));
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
  #[TestDox('matches and lucky options default to 0')]
  public function optionsDefaultToZero(): void {
    $definition = $this->command->getDefinition();

    $this->assertSame('0', $definition->getOption('matches')->getDefault());
    $this->assertSame('0', $definition->getOption('lucky')->getDefault());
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

  /**
   * Invalid matches option values.
   *
   * @return array<string, array{string}>
   *   The values.
   */
  public static function invalidMatchesProvider(): array {
    return [
      'negative' => ['-1'],
      'more than drawn balls' => ['6'],
      'not a number' => ['two'],
    ];
  }

  /**
   * Tests execute() with an invalid matches option.
   *
   * @param string $matches
   *   The matches option.
   */
  #[Test]
  #[TestDox('execute() with invalid matches writes error and returns failure')]
  #[DataProvider('invalidMatchesProvider')]
  public function executeWithInvalidMatchesReturnsFailure(string $matches): void {
    $this->databaseConnection->expects($this->never())->method('insert');
    $output = $this->buildOutputExpecting('Invalid matches. Please use a number between 0 and 5.');

    $result = $this->command->execute($this->buildInput('last', $matches), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with invalid lucky writes error and returns failure')]
  public function executeWithInvalidLuckyReturnsFailure(): void {
    $this->databaseConnection->expects($this->never())->method('insert');
    $output = $this->buildOutputExpecting('Invalid lucky. Please use 0 or 1.');

    $result = $this->command->execute($this->buildInput('last', '0', '2'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with type next replaces the prediction of the upcoming draw')]
  public function executeWithTypeNextReplacesPredictionOfUpcomingDraw(): void {
    $this->jpfDatabase->expects($this->once())->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->expectDbReplace(1);

    $result = $this->command->execute($this->buildInput('next'), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertReplacedPredictions([43]);
  }

  /**
   * Expected results of the last prediction.
   *
   * @return array<string, array{int, bool}>
   *   The good numbers count and whether the lucky ball is matched.
   */
  public static function lastResultProvider(): array {
    return [
      '0/0 (default)' => [0, FALSE],
      '0/1' => [0, TRUE],
      '2/1' => [2, TRUE],
      '4/0' => [4, FALSE],
      '5/1' => [5, TRUE],
    ];
  }

  /**
   * Tests execute() with type last and a given result.
   *
   * @param int $matches
   *   The good numbers count.
   * @param bool $lucky
   *   Whether the lucky ball is matched.
   */
  #[Test]
  #[TestDox('execute() with type last replaces the last draw prediction with the requested result')]
  #[DataProvider('lastResultProvider')]
  public function executeWithTypeLastReplacesPredictionWithResult(int $matches, bool $lucky): void {
    $this->jpfDatabase->expects($this->once())->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->expectDbReplace(1);

    $result = $this->command->execute(
      $this->buildInput('last', (string) $matches, $lucky ? '1' : '0'),
      $this->createMock(OutputInterface::class),
    );

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertReplacedPredictions([42]);

    $fields = $this->insertedFields[0];
    $this->assertCount($matches, array_intersect($this->classicBalls($fields), [3, 22, 33, 35, 37]));
    $this->assertSame($lucky, $fields[Balls::Lucky->columnName()] === 6);
  }

  #[Test]
  #[TestDox('execute() with type both replaces last then next predictions')]
  public function executeWithTypeBothReplacesLastThenNextPredictions(): void {
    $this->jpfDatabase->expects($this->once())->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->expectDbReplace(2);

    $result = $this->command->execute($this->buildInput('both'), $this->createMock(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertReplacedPredictions([42, 43]);
  }

  #[Test]
  #[TestDox('execute() without any draw writes error and returns failure')]
  public function executeWithoutDrawWritesErrorAndReturnsFailure(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(FALSE);
    $this->databaseConnection->expects($this->never())->method('insert');
    $output = $this->buildOutputExpecting('No draw in database.');

    $result = $this->command->execute($this->buildInput('next'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() on success writes a confirmation message and invalidates homepage_data cache tag')]
  public function executeOnSuccessWritesMessageAndInvalidatesCacheTag(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->expectDbReplace(1);
    $this->cacheTagsInvalidator->expects($this->once())
      ->method('invalidateTags')
      ->with(['homepage_data']);
    $output = $this->buildOutputExpecting('Next prediction(s) successfully mocked.');

    $this->command->execute($this->buildInput('next'), $output);
  }

}
