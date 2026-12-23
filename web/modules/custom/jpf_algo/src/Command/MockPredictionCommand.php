<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Command;

use Drupal\Core\Database\DatabaseException;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\jpf_algo\Services\PredictionSaver;
use Drupal\jpf_algo\Services\PredictionSaverInterface;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\Database;
use Drupal\jpf_store\Services\DatabaseInterface;
use Random\Randomizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mocks predictions in the DB (last and next draws).
 *
 * A Symfony Console command of the Drupal command line tool (vendor/bin/dr).
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[AsCommand(
  name: self::NAME,
  description: 'Mock a prediction in the DB.',
  aliases: ['mockpred'],
)]
final class MockPredictionCommand extends Command {

  use StringTranslationTrait;

  /**
   * The command name.
   */
  public const string NAME = 'mock-prediction';

  /**
   * Allowed types for mocked predictions.
   */
  private const array ALLOWED_TYPES = ['last', 'next', 'both'];

  /**
   * The MockPredictionCommand constructor.
   *
   * @param \Drupal\jpf_store\Services\DatabaseInterface $jpfDatabase
   *   JPF database service.
   * @param \Drupal\jpf_algo\Services\PredictionSaverInterface $predictionSaver
   *   The prediction saver.
   */
  public function __construct(
    #[Autowire(service: Database::class)]
    private readonly DatabaseInterface $jpfDatabase,
    #[Autowire(service: PredictionSaver::class)]
    private readonly PredictionSaverInterface $predictionSaver,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addArgument('type', InputArgument::OPTIONAL, 'Prediction type (last, next, both).')
      ->addOption(
        'matches',
        NULL,
        InputOption::VALUE_REQUIRED,
        'Good numbers of the last prediction (0 to the drawn balls count).',
        '0',
      )
      ->addOption(
        'lucky',
        NULL,
        InputOption::VALUE_REQUIRED,
        'Lucky ball of the last prediction matched (0 or 1).',
        '0',
      )
      ->addUsage('mock-prediction next')
      ->addUsage('mockpred both')
      ->addUsage('mockpred last --matches=2 --lucky=1');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(InputInterface $input, OutputInterface $output): int {
    $type = $input->getArgument('type');

    if (!in_array($type, self::ALLOWED_TYPES, TRUE)) {
      $msg = $this->t('Invalid type. Please use one of these allowed types: @types.', [
        '@types' => implode(', ', self::ALLOWED_TYPES),
      ]);
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    $current_version = Versions::currentVersion();

    if (!$current_version instanceof Versions) {
      $msg = $this->t('Invalid current version.');
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    $result = $this->lastResult($input, $output, $current_version);

    if ($result === NULL) {
      return Command::FAILURE;
    }

    $last_record = $this->jpfDatabase->getLastRecord();

    if (!is_array($last_record) || !is_numeric($last_record['id'] ?? NULL)) {
      $msg = $this->t('No draw in database.');
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    try {
      $this->mock($type, $current_version, $last_record, $result);
    }
    catch (DatabaseException $exception) {
      $msg = $this->t('Unable to save the prediction(s): @error', ['@error' => $exception->getMessage()]);
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    $msg = $this->t('@type prediction(s) successfully mocked.', ['@type' => ucfirst($type)]);
    $output->writeln($msg->render());

    return Command::SUCCESS;
  }

  /**
   * Reads the expected result of the last prediction from the options.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output.
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   *
   * @return array{matches: int, lucky: bool}|null
   *   The good numbers count and whether the lucky ball is matched, NULL when
   *   an option is invalid.
   */
  private function lastResult(InputInterface $input, OutputInterface $output, Versions $current_version): ?array {
    $matches = filter_var($input->getOption('matches'), FILTER_VALIDATE_INT, [
      'options' => ['min_range' => 0, 'max_range' => $current_version->drawnBalls()],
    ]);

    if ($matches === FALSE) {
      $msg = $this->t('Invalid matches. Please use a number between 0 and @max.', [
        '@max' => $current_version->drawnBalls(),
      ]);
      $output->writeln($msg->render());

      return NULL;
    }

    $lucky = filter_var($input->getOption('lucky'), FILTER_VALIDATE_INT, [
      'options' => ['min_range' => 0, 'max_range' => 1],
    ]);

    if ($lucky === FALSE) {
      $msg = $this->t('Invalid lucky. Please use 0 or 1.');
      $output->writeln($msg->render());

      return NULL;
    }

    return ['matches' => $matches, 'lucky' => $lucky === 1];
  }

  /**
   * Mocks the predictions of the given type.
   *
   * @param string $type
   *   The type (last, next, both).
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param array<string, string|null> $last_record
   *   The last draw record.
   * @param array{matches: int, lucky: bool} $result
   *   The expected result of the last prediction.
   *
   * @throws \Drupal\Core\Database\DatabaseException
   *   Database error while saving a prediction.
   */
  private function mock(string $type, Versions $current_version, array $last_record, array $result): void {
    if (in_array($type, ['last', 'both'], TRUE)) {
      $this->mockLast($current_version, $last_record, ...$result);
    }

    if (!in_array($type, ['next', 'both'], TRUE)) {
      return;
    }

    // The next prediction is linked to the upcoming draw ID.
    $this->mockNext($current_version, (int) $last_record['id'] + 1);
  }

  /**
   * Mocks the prediction of the last draw with the given result.
   *
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param array<string, string|null> $last_record
   *   The last draw record.
   * @param int $matches
   *   The number of good numbers.
   * @param bool $lucky
   *   Whether the lucky ball is matched.
   *
   * @throws \Drupal\Core\Database\DatabaseException
   *   Database error while saving the prediction.
   */
  private function mockLast(Versions $current_version, array $last_record, int $matches, bool $lucky): void {
    $draw_balls = Balls::classicBallsColumn()
      |> array_flip(...)
      |> (static fn (array $columns): array => array_intersect_key($last_record, $columns))
      |> (static fn (array $values): array => array_filter($values, is_numeric(...)))
      |> (static fn (array $values): array => array_map(intval(...), $values))
      |> array_values(...);
    $draw_lucky = (int) ($last_record[Balls::Lucky->columnName()] ?? 0);

    $balls = [
      ...$this->randomNumbers($draw_balls, $matches),
      ...$this->randomNumbers(
        array_diff(Balls::classicNumbers(), $draw_balls),
        $current_version->drawnBalls() - $matches,
      ),
    ];
    sort($balls);

    $lucky_ball = $lucky
      ? $draw_lucky
      : (
        array_diff(Balls::luckyNumbers(), [$draw_lucky])
          |> (fn (array $numbers): array => $this->randomNumbers($numbers, 1))
          |> array_first(...)
      );

    $this->predictionSaver->save($current_version, (int) $last_record['id'], $balls, $lucky_ball);
  }

  /**
   * Mocks the prediction of the upcoming draw (random balls).
   *
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param int $draw_id
   *   The upcoming draw ID.
   *
   * @throws \Drupal\Core\Database\DatabaseException
   *   Database error while saving the prediction.
   */
  private function mockNext(Versions $current_version, int $draw_id): void {
    $balls = $this->randomNumbers(Balls::classicNumbers(), $current_version->drawnBalls());
    // Sorted, as the predictions of the engines.
    sort($balls);
    $lucky_ball = Balls::luckyNumbers()
      |> (fn (array $numbers): array => $this->randomNumbers($numbers, 1))
      |> array_first(...);

    $this->predictionSaver->save($current_version, $draw_id, $balls, $lucky_ball);
  }

  /**
   * Picks distinct random numbers.
   *
   * @param array<int> $numbers
   *   The candidate numbers.
   * @param int $count
   *   How many numbers to pick (at most the candidates count).
   *
   * @return list<int>
   *   The picked numbers.
   */
  private function randomNumbers(array $numbers, int $count): array {
    // Never more than the candidates (ValueError), e.g. incomplete last draw.
    $count = min($count, count($numbers));

    if ($count <= 0 || $numbers === []) {
      return [];
    }

    $randomizer = new Randomizer();
    $keys = $randomizer->pickArrayKeys($numbers, $count);

    return $keys
      |> array_flip(...)
      |> (static fn (array $picked): array => array_intersect_key($numbers, $picked))
      |> array_values(...)
      |> $randomizer->shuffleArray(...);
  }

}
