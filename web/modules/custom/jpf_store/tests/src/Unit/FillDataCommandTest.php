<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\jpf_store\Drush\Commands\FillDataCommand;
use Drupal\Tests\jpf_utils\Unit\DrushOutputFunctionsTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(FillDataCommand::class)]
#[Group('Custom')]
#[TestDox('Store: FillDataCommand unit')]
final class FillDataCommandTest extends UnitTestCase {

  use DrushOutputFunctionsTrait;

  private FillDataCommand $command;

  /**
   * {@inheritdoc}
   */
  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();
    self::loadDrushOutputFunctions();
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $this->command = new FillDataCommand();
  }

  /**
   * Invalid options and the expected CLI message.
   *
   * @return array<string, array{mixed, mixed, string}>
   *   The versions option, the all option and the expected message.
   */
  public static function invalidOptionsProvider(): array {
    return [
      'both options' => ['v5', TRUE, 'Do not use "versions" and "all" options together.'],
      'no option' => [NULL, FALSE, 'You must use at least one option between "versions" and "all".'],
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

  #[Test]
  #[TestDox('execute() returns FAILURE and writes the error message for invalid options')]
  #[DataProvider('invalidOptionsProvider')]
  public function executeReturnsFailureForInvalidOptions(mixed $versions, mixed $all, string $message): void {
    $output = $this->createMock(OutputInterface::class);
    $output->expects($this->once())
      ->method('writeln')
      ->with($message);

    $result = $this->command->execute($this->buildInput($versions, $all), $output);

    $this->assertSame(Command::FAILURE, $result);
  }

}
