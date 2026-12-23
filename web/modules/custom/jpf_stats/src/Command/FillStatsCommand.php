<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Command;

use Drupal\Core\Cache\Cache;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\drush_batch_bar\BatchBarFactory;
use Drupal\jpf_stats\Batch\FillStatsBatch;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fills the stats tables in the DB (current version).
 *
 * A Symfony Console command of the Drupal command line tool (vendor/bin/dr).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Fill stats in DB.',
  aliases: ['fls'],
)]
final class FillStatsCommand extends Command {

  use StringTranslationTrait;

  /**
   * The command name.
   */
  public const string NAME = 'fill-lotto-stats';

  /**
   * The FillStatsCommand constructor.
   *
   * @param \Drupal\drush_batch_bar\BatchBarFactory $batchBarFactory
   *   The batch bar factory.
   */
  public function __construct(
    private readonly BatchBarFactory $batchBarFactory,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this->addUsage('fill-lotto-stats');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(InputInterface $input, OutputInterface $output): int {
    $version = Versions::currentVersion();

    if (!$version instanceof Versions) {
      $msg = $this->t('Invalid current version.');
      $output->writeln($msg->render());

      return Command::FAILURE;
    }

    $success = TRUE;

    foreach (array_keys(SchemaInterface::LOTTO_STATS_TABLES) as $type) {
      $batch = $this->batchBarFactory->create(
        operations: FillStatsBatch::operations($version, $type),
        title: $type === 'balls'
          ? new TranslatableMarkup('Fill stats in database for balls.')
          : new TranslatableMarkup('Fill stats in database for lucky balls.'),
        finished: [
          FillStatsBatch::class,
          'finished',
        ],
      );

      $success = $batch->execute($output) && $success;
    }

    Cache::invalidateTags([SchemaInterface::LOTTO_STATS_CACHE_TAG]);

    return $success
      ? Command::SUCCESS
      : Command::FAILURE;
  }

}
