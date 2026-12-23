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
#[CoversFunction('jpf_stats_update_11001')]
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

  #[Test]
  #[TestDox('hook_update_11001() widens the percentage column of existing stats tables to store 100 %')]
  public function update11001WidensPercentage(): void {
    $this->installSchema('jpf_stats', array_values(SchemaInterface::LOTTO_STATS_TABLES));
    $database = $this->container->get('database');
    $old_spec = [
      'type' => 'numeric',
      'description' => 'Percentage',
      'not null' => FALSE,
      'unsigned' => TRUE,
      'precision' => 6,
      'scale' => 4,
    ];

    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table) {
      $database->schema()->changeField($table, 'percentage', 'percentage', $old_spec);
    }

    $this->container->get('module_handler')->loadInclude('jpf_stats', 'install');
    jpf_stats_update_11001();

    foreach (SchemaInterface::LOTTO_STATS_TABLES as $table) {
      $database->insert($table)->fields(['ball' => 1, 'count' => 3, 'percentage' => 100])->execute();

      $this->assertSame(
        '100.0000',
        $database->select($table, 't')->fields('t', ['percentage'])->execute()?->fetchField(),
        "Table $table stores 100 %.",
      );
    }
  }

}
