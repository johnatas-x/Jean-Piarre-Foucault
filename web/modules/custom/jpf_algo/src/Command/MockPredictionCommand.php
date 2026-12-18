<?php

declare(strict_types=1);

namespace Drupal\jpf_algo\Command;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Database\Connection;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\jpf_algo\Entity\Prediction;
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
 * Mock a prediction in the DB.
 *
 * A plain Symfony Console command, found by vendor/bin/dr. Drush 13 runs it
 * through \Drupal\jpf_algo\Drush\Commands\MockPredictionCommand.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[AsCommand(
  name: self::NAME,
  description: 'Mock a prediction in the DB.',
  aliases: ['mockpred'],
)]
class MockPredictionCommand extends Command {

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
   * @param \Drupal\Core\Database\Connection $databaseConnection
   *   The database connection.
   */
  public function __construct(
    #[Autowire(service: Database::class)]
    private readonly DatabaseInterface $jpfDatabase,
    private readonly Connection $databaseConnection,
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
   *
   * @throws \Exception
   */
  public function execute(InputInterface $input, OutputInterface $output): int {
    $type = $input->getArgument('type');

    if (!in_array($type, self::ALLOWED_TYPES, TRUE)) {
      $msg = $this->t('Invalid type. Please use one of these allowed types: @types.', ['@types' => implode(
        ', ',
        self::ALLOWED_TYPES,
      )]);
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

    if (in_array($type, ['last', 'both'], TRUE)) {
      $this->mockLast($current_version, $last_record, ...$result);
    }

    // The next prediction is linked to the upcoming draw ID.
    if (in_array($type, ['next', 'both'], TRUE)) {
      $this->mockNext($current_version, (int) $last_record['id'] + 1);
    }

    $msg = $this->t('@type prediction(s) successfully mocked.', ['@type' => ucfirst($type)]);
    $output->writeln($msg->render());
    Cache::invalidateTags(['homepage_data']);

    return Command::SUCCESS;
  }

  /**
   * Read the expected result of the last prediction from the options.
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
   * Mock the prediction of the last draw with the given result.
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
   * @throws \Exception
   */
  private function mockLast(Versions $current_version, array $last_record, int $matches, bool $lucky): void {
    $draw_balls = array_values(array_map(
      intval(...),
      array_filter(
        array_intersect_key($last_record, array_flip(Balls::classicBallsColumn())),
        is_numeric(...),
      ),
    ));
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
      : array_first($this->randomNumbers(array_diff(Balls::luckyNumbers(), [$draw_lucky]), 1));

    $this->save($current_version, (int) $last_record['id'], $balls, $lucky_ball);
  }

  /**
   * Mock the prediction of the upcoming draw (random balls).
   *
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param int $draw_id
   *   The upcoming draw ID.
   *
   * @throws \Exception
   */
  private function mockNext(Versions $current_version, int $draw_id): void {
    $balls = $this->randomNumbers(Balls::classicNumbers(), $current_version->drawnBalls());

    $this->save($current_version, $draw_id, $balls, array_first($this->randomNumbers(Balls::luckyNumbers(), 1)));
  }

  /**
   * Pick distinct random numbers.
   *
   * @param array<int> $numbers
   *   The candidate numbers.
   * @param int $count
   *   How many numbers to pick.
   *
   * @return list<int>
   *   The picked numbers.
   */
  private function randomNumbers(array $numbers, int $count): array {
    if ($count <= 0 || $numbers === []) {
      return [];
    }

    $randomizer = new Randomizer();
    $keys = $randomizer->pickArrayKeys($numbers, $count);

    return $randomizer->shuffleArray(array_values(array_intersect_key($numbers, array_flip($keys))));
  }

  /**
   * Replace the prediction of a draw in the DB.
   *
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param int $draw_id
   *   The draw ID linked to the prediction.
   * @param list<int> $balls
   *   The classic balls.
   * @param int|null $lucky
   *   The lucky ball.
   *
   * @throws \Exception
   */
  private function save(Versions $current_version, int $draw_id, array $balls, ?int $lucky): void {
    $fields = [
      'draw_id' => $draw_id,
      'version' => $current_version->value,
      Balls::Lucky->columnName() => $lucky,
      ...array_combine(array_slice(Balls::classicBallsColumn(), 0, count($balls)), $balls),
    ];

    $this->databaseConnection
      ->delete(Prediction::LOTTO_PREDICT_TABLE)
      ->condition('draw_id', $draw_id)
      ->execute();

    $this->databaseConnection
      ->insert(Prediction::LOTTO_PREDICT_TABLE)
      ->fields($fields)
      ->execute();
  }

}
