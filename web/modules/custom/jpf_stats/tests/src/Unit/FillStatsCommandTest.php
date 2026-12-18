<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Unit;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\drush_batch_bar\BatchBar;
use Drupal\drush_batch_bar\BatchBarFactory;
use Drupal\jpf_stats\Command\FillStatsCommand;
use Drupal\jpf_store\Services\SchemaInterface;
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

#[CoversClass(FillStatsCommand::class)]
#[Group('Custom')]
#[TestDox('Stats: FillStatsCommand unit')]
final class FillStatsCommandTest extends UnitTestCase {

  private FillStatsCommand $command;
  private BatchBarFactory&MockObject $batchBarFactory;
  private CacheTagsInvalidatorInterface&MockObject $cacheTagsInvalidator;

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

    $this->batchBarFactory = $this->createMock(BatchBarFactory::class);
    $this->command = new FillStatsCommand($this->batchBarFactory);
  }

  /**
   * Batch results and the expected command result.
   *
   * @return array<string, array{list<bool>, int}>
   *   The results of the balls and lucky balls batches, the command result.
   */
  public static function batchResultsProvider(): array {
    return [
      'both succeed' => [[TRUE, TRUE], Command::SUCCESS],
      'balls batch fails' => [[FALSE, TRUE], Command::FAILURE],
      'lucky balls batch fails' => [[TRUE, FALSE], Command::FAILURE],
    ];
  }

  #[Test]
  #[TestDox('NAME constant equals fill-lotto-stats')]
  public function nameConstantEqualsFillLottoStats(): void {
    $this->assertSame('fill-lotto-stats', FillStatsCommand::NAME);
  }

  #[Test]
  #[TestDox('Command is registered with its name, fls alias and usage')]
  public function commandHasNameAliasAndUsage(): void {
    $this->assertSame(FillStatsCommand::NAME, $this->command->getName());
    $this->assertSame(['fls'], $this->command->getAliases());
    $this->assertSame(['fill-lotto-stats'], $this->command->getUsages());
  }

  /**
   * @param list<bool> $results
   *   The results of the balls and lucky balls batches.
   * @param int $expected
   *   The expected command result.
   */
  #[Test]
  #[TestDox('execute() runs one batch per stats table, invalidates the stats cache and returns the batches result')]
  #[DataProvider('batchResultsProvider')]
  public function executeRunsOneBatchPerStatsTable(array $results, int $expected): void {
    $output = $this->createMock(OutputInterface::class);
    $batches = array_map(function (bool $result) use ($output): BatchBar {
      $batch = $this->createMock(BatchBar::class);
      $batch->expects($this->once())
        ->method('execute')
        ->with($output)
        ->willReturn($result);

      return $batch;
    }, $results);

    $this->batchBarFactory->expects($this->exactly(count(SchemaInterface::LOTTO_STATS_TABLES)))
      ->method('create')
      ->willReturnOnConsecutiveCalls(...$batches);
    $this->cacheTagsInvalidator->expects($this->once())
      ->method('invalidateTags')
      ->with([SchemaInterface::LOTTO_STATS_CACHE_TAG]);

    $this->assertSame($expected, $this->command->execute($this->createMock(InputInterface::class), $output));
  }

}
