<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Unit;

use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_algo\Command\MockPredictionCommand;
use Drupal\jpf_algo\Services\PredictionSaverInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\DatabaseInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(MockPredictionCommand::class)]
#[Group('Custom')]
#[TestDox('Algo: MockPredictionCommand unit')]
final class MockPredictionCommandTest extends UnitTestCase {

  // Stubs by default: a test replaces the ones it sets expectations on with
  // mocks, before the command is built.
  private DatabaseInterface&Stub $jpfDatabase;
  private PredictionSaverInterface&Stub $predictionSaver;

  /**
   * Fields of the saved predictions.
   *
   * @var list<array<string, int|string|null>>
   */
  private array $insertedFields = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->jpfDatabase = $this->createStub(DatabaseInterface::class);
    $this->predictionSaver = $this->createStub(PredictionSaverInterface::class);
  }

  /**
   * Builds the command with the current test doubles.
   *
   * @return \Drupal\jpf_algo\Command\MockPredictionCommand
   *   The command.
   */
  private function command(): MockPredictionCommand {
    return new MockPredictionCommand(
      $this->jpfDatabase,
      $this->predictionSaver,
    );
  }

  /**
   * Expects the last draw record to be loaded once.
   */
  private function expectLastRecord(): void {
    $jpf_database = $this->createMock(DatabaseInterface::class);
    $jpf_database->expects($this->once())->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->jpfDatabase = $jpf_database;
  }

  /**
   * Expects no prediction to be saved.
   */
  private function expectNoSave(): void {
    $prediction_saver = $this->createMock(PredictionSaverInterface::class);
    $prediction_saver->expects($this->never())->method('save');
    $this->predictionSaver = $prediction_saver;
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
   * Builds an InputInterface stub returning the given type and options.
   *
   * @param string|null $type
   *   The type argument.
   * @param string $matches
   *   The matches option.
   * @param string $lucky
   *   The lucky option.
   *
   * @return \Symfony\Component\Console\Input\InputInterface
   *   The input stub.
   */
  private function buildInput(?string $type, string $matches = '0', string $lucky = '0'): InputInterface {
    $input = $this->createStub(InputInterface::class);
    $input->method('getArgument')->willReturnMap([['type', $type]]);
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
   * @param int $times
   *   The number of replacements.
   */
  private function expectDbReplace(int $times): void {
    $prediction_saver = $this->createMock(PredictionSaverInterface::class);
    $this->predictionSaver = $prediction_saver;
    $prediction_saver->expects($this->exactly($times))
      ->method('save')
      ->willReturnCallback(function (Versions $version, int $draw_id, array $balls, ?int $lucky): void {
        $this->insertedFields[] = [
          'draw_id' => $draw_id,
          'version' => $version->value,
          Balls::Lucky->columnName() => $lucky,
          ...(Balls::classicBallsColumn()
            |> (static fn (array $columns): array => array_slice($columns, 0, count($balls)))
            |> (static fn (array $columns): array => array_combine($columns, $balls))),
        ];
      });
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
   * Gets the classic balls of the inserted prediction fields.
   *
   * @param array<string, int|string|null> $fields
   *   The inserted fields.
   *
   * @return list<int|string|null>
   *   The classic balls.
   */
  private function classicBalls(array $fields): array {
    return Balls::classicBallsColumn()
      |> array_flip(...)
      |> (static fn (array $columns): array => array_intersect_key($fields, $columns))
      |> array_values(...);
  }

  #[Test]
  #[TestDox('NAME constant equals mock-prediction')]
  public function nameConstantEqualsMockPrediction(): void {
    $this->assertSame('mock-prediction', MockPredictionCommand::NAME);
  }

  #[Test]
  #[TestDox('matches and lucky options default to 0')]
  public function optionsDefaultToZero(): void {
    $definition = $this->command()->getDefinition();

    $this->assertSame('0', $definition->getOption('matches')->getDefault());
    $this->assertSame('0', $definition->getOption('lucky')->getDefault());
  }

  #[Test]
  #[TestDox('execute() with invalid type writes error and returns failure')]
  public function executeWithInvalidTypeWritesErrorAndReturnsFailure(): void {
    $this->expectNoSave();
    $output = $this->buildOutputExpecting('Invalid type. Please use one of these allowed types: last, next, both.');

    $result = $this->command()->execute($this->buildInput('invalid'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with null type returns failure')]
  public function executeWithNullTypeReturnsFailure(): void {
    $this->expectNoSave();

    $result = $this->command()->execute($this->buildInput(NULL), $this->createStub(OutputInterface::class));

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
    $this->expectNoSave();
    $output = $this->buildOutputExpecting('Invalid matches. Please use a number between 0 and 5.');

    $result = $this->command()->execute($this->buildInput('last', $matches), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with invalid lucky writes error and returns failure')]
  public function executeWithInvalidLuckyReturnsFailure(): void {
    $this->expectNoSave();
    $output = $this->buildOutputExpecting('Invalid lucky. Please use 0 or 1.');

    $result = $this->command()->execute($this->buildInput('last', '0', '2'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with type next replaces the prediction of the upcoming draw')]
  public function executeWithTypeNextReplacesPredictionOfUpcomingDraw(): void {
    $this->expectLastRecord();
    $this->expectDbReplace(1);

    $result = $this->command()->execute($this->buildInput('next'), $this->createStub(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertReplacedPredictions([43]);
    $balls = $this->classicBalls($this->insertedFields[0]);
    $sorted = $balls;
    sort($sorted);
    $this->assertSame($sorted, $balls);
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
    $this->expectLastRecord();
    $this->expectDbReplace(1);

    $lucky_option = $lucky
      ? '1'
      : '0';
    $result = $this->command()->execute(
      $this->buildInput('last', (string) $matches, $lucky_option),
      $this->createStub(OutputInterface::class),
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
    $this->expectLastRecord();
    $this->expectDbReplace(2);

    $result = $this->command()->execute($this->buildInput('both'), $this->createStub(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $this->assertReplacedPredictions([42, 43]);
  }

  #[Test]
  #[TestDox('execute() without any draw writes error and returns failure')]
  public function executeWithoutDrawWritesErrorAndReturnsFailure(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(NULL);
    $this->expectNoSave();
    $output = $this->buildOutputExpecting('No draw in database.');

    $result = $this->command()->execute($this->buildInput('next'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() on success writes a confirmation message')]
  public function executeOnSuccessWritesMessage(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->expectDbReplace(1);
    $output = $this->buildOutputExpecting('Next prediction(s) successfully mocked.');

    $this->command()->execute($this->buildInput('next'), $output);
  }

  #[Test]
  #[TestDox('execute() on a database error writes the error and returns failure')]
  public function executeOnDatabaseErrorReturnsFailure(): void {
    $this->jpfDatabase->method('getLastRecord')->willReturn(self::LAST_RECORD);
    $this->predictionSaver->method('save')->willThrowException(new DatabaseExceptionWrapper('Insert failed'));
    $output = $this->buildOutputExpecting('Unable to save the prediction(s): Insert failed');

    $result = $this->command()->execute($this->buildInput('next'), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

  #[Test]
  #[TestDox('execute() with type last and an incomplete last draw keeps only the available good numbers')]
  public function executeWithIncompleteLastDraw(): void {
    $last_record = ['ball_3' => NULL, 'ball_4' => NULL, 'ball_5' => NULL] + self::LAST_RECORD;
    $this->jpfDatabase->method('getLastRecord')->willReturn($last_record);
    $this->expectDbReplace(1);

    $result = $this->command()->execute($this->buildInput('last', '5'), $this->createStub(OutputInterface::class));

    $this->assertSame(Command::SUCCESS, $result);
    $matched = array_intersect($this->classicBalls($this->insertedFields[0]), [3, 22, 33, 35, 37]);
    $this->assertSame([3, 22], array_values($matched));
  }

}
