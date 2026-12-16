<?php

declare(strict_types=1);

namespace Drupal\jpf_stats\Drush\Commands;

use Drupal\Core\Cache\Cache;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\drush_batch_bar\Commands\DrushBatchCommands;
use Drupal\jpf_stats\Batch\FillStatsBatch;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Fill stats in DB.
 */
#[AsCommand(
  name: self::NAME,
  description: 'Fill stats in DB.',
  aliases: ['fls'],
)]
final class FillStatsCommand extends Command {

  use AutowireTrait;

  /**
   * The command name.
   */
  public const string NAME = 'fill-lotto-stats';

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
      /** @var string $msg */
      $msg = dt('Invalid current version.');
      $output->writeln($msg);

      return Command::FAILURE;
    }

    $success = TRUE;

    foreach (array_keys(SchemaInterface::LOTTO_STATS_TABLES) as $type) {
      $batch = new DrushBatchCommands(
        operations: FillStatsBatch::operations($version, $type),
        title: $type === 'balls'
          ? new TranslatableMarkup('Fill stats in database for balls.')
          : new TranslatableMarkup('Fill stats in database for lucky balls.'),
        finished: [
          FillStatsBatch::class,
          'finished',
        ],
      );

      $success = $batch->execute() && $success;
    }

    Cache::invalidateTags([SchemaInterface::LOTTO_STATS_CACHE_TAG]);

    return $success
      ? Command::SUCCESS
      : Command::FAILURE;
  }

}
