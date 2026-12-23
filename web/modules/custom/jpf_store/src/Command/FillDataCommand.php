<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Command;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\drush_batch_bar\BatchBarFactory;
use Drupal\jpf_store\Batch\FillDataBatch;
use Drupal\jpf_store\Enum\Versions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Imports the draws of the versioned CSV files into the DB.
 *
 * A Symfony Console command of the Drupal command line tool (vendor/bin/dr).
 */
#[AsCommand(
  name: self::NAME,
  description: 'Fill data from CSV to DB.',
  aliases: ['fldd'],
)]
final class FillDataCommand extends Command {

  use StringTranslationTrait;

  /**
   * The command name.
   */
  public const string NAME = 'fill-lotto-draws-data';

  /**
   * The FillDataCommand constructor.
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
    $this->addOption(
      'loto-versions',
      NULL,
      InputOption::VALUE_REQUIRED,
      'List of versions to fill, separated with a comma.',
    )
      ->addOption('all', NULL, InputOption::VALUE_NONE, 'Fill all versions.')
      ->addUsage('fill-lotto-draws-data --loto-versions=v1,v2')
      ->addUsage('fldd --all');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(InputInterface $input, OutputInterface $output): int {
    $operations = $this->optionsChecker($input->getOption('loto-versions'), $input->getOption('all'), $output);

    if ($operations === NULL) {
      return Command::FAILURE;
    }

    $batch = $this->batchBarFactory->create(
      operations: FillDataBatch::operations($operations),
      title: new TranslatableMarkup('Import data to database.'),
      finished: [
        FillDataBatch::class,
        'finished',
      ],
    );

    return $batch->execute($output)
      ? Command::SUCCESS
      : Command::FAILURE;
  }

  /**
   * Checks the options and gets the versions to fill.
   *
   * @param mixed $versions
   *   List of versions to fill, separated with a comma.
   * @param mixed $all
   *   Fill all versions if TRUE.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   *
   * @return array<string>|null
   *   The options to fill, NULL if error.
   */
  private function optionsChecker(mixed $versions, mixed $all, OutputInterface $output): ?array {
    if (is_string($versions) && $all === TRUE) {
      $msg = $this->t('Do not use "loto-versions" and "all" options together.');
      $output->writeln($msg->render());

      return NULL;
    }

    if ($versions === NULL && $all === FALSE) {
      $msg = $this->t('You must use at least one option between "loto-versions" and "all".');
      $output->writeln($msg->render());

      return NULL;
    }

    if (is_string($versions)) {
      $versions_array = explode(',', $versions)
        |> (static fn (array $values): array => array_map(trim(...), $values))
        |> array_unique(...);
      $not_allowed_versions = array_diff($versions_array, Versions::values());

      if (!empty($not_allowed_versions)) {
        $items = implode(', ', $not_allowed_versions);

        if (count($not_allowed_versions) === 1) {
          $msg = $this->t('This version is undefined or not allowed: @items', ['@items' => $items]);
          $output->writeln($msg->render());

          return NULL;
        }

        $msg = $this->t('These versions are undefined or not allowed: @items', ['@items' => $items]);
        $output->writeln($msg->render());

        return NULL;
      }
    }

    return $versions_array ?? Versions::values();
  }

}
