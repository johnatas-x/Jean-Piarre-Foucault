<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_stats\Kernel;

use Drupal\jpf_store\Services\Schema;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\jpf_utils\Kernel\TableAssertionsTrait;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('Custom')]
#[TestDox('Stats: Install hooks kernel')]
#[CoversFunction('jpf_stats_schema')]
#[RunTestsInSeparateProcesses]
final class JpfStatsInstallKernelTest extends KernelTestBase {

  use TableAssertionsTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store', 'jpf_stats'];

  #[Test]
  #[TestDox('hook_schema() creates both stats tables, friends columns on balls table only')]
  public function schemaCreatesStatsTables(): void {
    $this->installSchema('jpf_stats', array_values(SchemaInterface::LOTTO_STATS_TABLES));
    $schema = $this->container->get(Schema::class);
    $stats_columns = array_column($schema->lottoStatsColumns(), 'name');
    $friends_columns = array_column($schema->friendsColumns(), 'name');

    $this->assertSame(['best_friend', 'worst_friend'], $friends_columns);
    $this->assertTableHasColumns(SchemaInterface::LOTTO_STATS_BALLS_TABLE, [...$stats_columns, ...$friends_columns]);
    $this->assertTableHasColumns(SchemaInterface::LOTTO_STATS_LUCKY_TABLE, $stats_columns);

    foreach ($friends_columns as $column) {
      $this->assertFalse(
        $this->container->get('database')->schema()->fieldExists(SchemaInterface::LOTTO_STATS_LUCKY_TABLE, $column),
        "Column $column does not exist on lucky stats table.",
      );
    }
  }

}
