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
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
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
      ->addUsage('mock-prediction next')
      ->addUsage('mockpred both');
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

    $last_record_id = $this->jpfDatabase->getLastRecordId();

    if ($last_record_id === NULL) {
      $msg = $this->t('No draw in database.');
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    if (in_array($type, ['last', 'both'], TRUE)) {
      $this->mock($current_version, $last_record_id);
    }

    // The next prediction is linked to the upcoming draw ID.
    if (in_array($type, ['next', 'both'], TRUE)) {
      $this->mock($current_version, $last_record_id + 1);
    }

    $msg = $this->t('@type prediction(s) successfully mocked.', ['@type' => ucfirst($type)]);
    $output->writeln($msg->render());
    Cache::invalidateTags(['homepage_data']);

    return Command::SUCCESS;
  }

  /**
   * Insert the mock into the DB.
   *
   * @param \Drupal\jpf_store\Enum\Versions $current_version
   *   The current version.
   * @param int $draw_id
   *   The draw ID linked to the prediction.
   *
   * @throws \Exception
   */
  private function mock(Versions $current_version, int $draw_id): void {
    $random_balls = [];
    $fields = [
      'draw_id' => $draw_id,
      'version' => $current_version->value,
      Balls::Lucky->columnName() => random_int(Balls::LUCKY_MIN, Balls::LUCKY_MAX),
    ];

    foreach (Balls::classicBalls() as $ball) {
      if (count($random_balls) === $current_version->drawnBalls()) {
        break;
      }

      do {
        $random_value = random_int(Balls::BALL_MIN, Balls::BALL_MAX);
      } while (in_array($random_value, $random_balls, TRUE));

      $random_balls[] = $random_value;
      $fields[$ball->columnName()] = $random_value;
    }

    $this->databaseConnection
      ->insert(Prediction::LOTTO_PREDICT_TABLE)
      ->fields($fields)
      ->execute();
  }

}
