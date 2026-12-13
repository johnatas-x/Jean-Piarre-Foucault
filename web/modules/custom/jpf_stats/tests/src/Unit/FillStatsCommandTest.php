<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Unit;

use Drupal\jpf_stats\Drush\Commands\FillStatsCommand;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Only metadata is tested: execute() runs a Drush batch (not unit testable).
 */
#[CoversClass(FillStatsCommand::class)]
#[Group('Custom')]
#[TestDox('Stats: FillStatsCommand unit')]
final class FillStatsCommandTest extends UnitTestCase {

  #[Test]
  #[TestDox('NAME constant equals fill-lotto-stats')]
  public function nameConstantEqualsFillLottoStats(): void {
    $this->assertSame('fill-lotto-stats', FillStatsCommand::NAME);
  }

  #[Test]
  #[TestDox('Command is registered with its name, fls alias and usage')]
  public function commandHasNameAliasAndUsage(): void {
    $command = new FillStatsCommand();

    $this->assertSame(FillStatsCommand::NAME, $command->getName());
    $this->assertSame(['fls'], $command->getAliases());
    $this->assertSame(['fill-lotto-stats'], $command->getUsages());
  }

}
