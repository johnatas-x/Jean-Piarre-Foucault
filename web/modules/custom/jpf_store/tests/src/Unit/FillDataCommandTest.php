<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\drush_batch_bar\BatchBar;
use Drupal\drush_batch_bar\BatchBarFactory;
use Drupal\jpf_store\Command\FillDataCommand;
use Drupal\jpf_store\Enum\Versions;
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

#[CoversClass(FillDataCommand::class)]
#[Group('Custom')]
#[TestDox('Store: FillDataCommand unit')]
final class FillDataCommandTest extends UnitTestCase {

  private FillDataCommand $command;
  private BatchBarFactory&MockObject $batchBarFactory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->batchBarFactory = $this->createMock(BatchBarFactory::class);
    $this->command = new FillDataCommand($this->batchBarFactory);
  }

  /**
   * Invalid options and the expected CLI message.
   *
   * @return array<string, array{mixed, mixed, string}>
   *   The versions option, the all option and the expected message.
   */
  public static function invalidOptionsProvider(): array {
    return [
      'both options' => ['v5', TRUE, 'Do not use "loto-versions" and "all" options together.'],
      'no option' => [NULL, FALSE, 'You must use at least one option between "loto-versions" and "all".'],
      'one unknown version' => ['v99', FALSE, 'This version is undefined or not allowed: v99'],
      'several unknown versions' => ['v1,v98,v99', FALSE, 'These versions are undefined or not allowed: v98, v99'],
    ];
  }

  /**
   * Builds a mocked InputInterface with the given option values.
   *
   * @param mixed $versions
   *   Value for the loto-versions option.
   * @param mixed $all
   *   Value for the all option.
   *
   * @return \Symfony\Component\Console\Input\InputInterface
   *   The input mock.
   */
  private function buildInput(mixed $versions, mixed $all): InputInterface {
    $input = $this->createMock(InputInterface::class);
    $input->method('getOption')->willReturnMap([
      ['loto-versions', $versions],
      ['all', $all],
    ]);

    return $input;
  }

  #[Test]
  #[TestDox('NAME constant equals fill-lotto-draws-data')]
  public function nameConstantEqualsFillLottoDrawsData(): void {
    $this->assertSame('fill-lotto-draws-data', FillDataCommand::NAME);
  }

  /**
   * Valid options, the expected versions and batch result.
   *
   * @return array<string, array{mixed, mixed, int, bool, int}>
   *   The versions option, the all option, the expected operations count,
   *   the batch result and the expected command result.
   */
  public static function validOptionsProvider(): array {
    return [
      'some versions' => ['v1,v2', FALSE, 2, TRUE, Command::SUCCESS],
      'versions with spaces and duplicates' => [' v1, v2,v1 ', FALSE, 2, TRUE, Command::SUCCESS],
      'all versions' => [NULL, TRUE, count(Versions::cases()), TRUE, Command::SUCCESS],
      'batch fails' => ['v5', FALSE, 1, FALSE, Command::FAILURE],
    ];
  }

  #[Test]
  #[TestDox('execute() runs a batch with one operation per version and returns its result')]
  #[DataProvider('validOptionsProvider')]
  public function executeRunsBatchForValidOptions(mixed $versions, mixed $all, int $count, bool $result, int $expected): void {
    $output = $this->createMock(OutputInterface::class);
    $batch = $this->createMock(BatchBar::class);
    $batch->expects($this->once())
      ->method('execute')
      ->with($output)
      ->willReturn($result);

    $this->batchBarFactory->expects($this->once())
      ->method('create')
      ->with($this->callback(static fn (array $operations): bool => count($operations) === $count))
      ->willReturn($batch);

    $this->assertSame($expected, $this->command->execute($this->buildInput($versions, $all), $output));
  }

  #[Test]
  #[TestDox('execute() returns FAILURE and writes the error message for invalid options')]
  #[DataProvider('invalidOptionsProvider')]
  public function executeReturnsFailureForInvalidOptions(mixed $versions, mixed $all, string $message): void {
    $output = $this->createMock(OutputInterface::class);
    $output->expects($this->once())
      ->method('writeln')
      ->with($message);
    $this->batchBarFactory->expects($this->never())->method('create');

    $result = $this->command->execute($this->buildInput($versions, $all), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

}
