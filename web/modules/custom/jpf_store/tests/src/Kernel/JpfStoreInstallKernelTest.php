<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Kernel;

use Drupal\jpf_store\Enum\Versions;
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
#[TestDox('Store: Install hooks kernel')]
#[CoversFunction('jpf_store_schema')]
#[CoversFunction('jpf_store_install')]
#[RunTestsInSeparateProcesses]
final class JpfStoreInstallKernelTest extends KernelTestBase {

  use TableAssertionsTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('jpf_store', [SchemaInterface::LOTTO_DRAWS_TABLE, SchemaInterface::LOTTO_VERSIONS]);
  }

  #[Test]
  #[TestDox('hook_schema() creates lotto_draws and lotto_versions tables with all columns')]
  public function schemaCreatesTablesWithAllColumns(): void {
    $schema = $this->container->get(Schema::class);

    $this->assertTableHasColumns(SchemaInterface::LOTTO_DRAWS_TABLE, array_column($schema->lottoDrawsColumns(), 'name'));
    $this->assertTableHasColumns(SchemaInterface::LOTTO_VERSIONS, array_column($schema->versionStatsColumns(), 'name'));
  }

  #[Test]
  #[TestDox('hook_install() inserts one lotto_versions row per version, with no draw')]
  public function installInsertsOneRowPerVersion(): void {
    $this->container->get('module_handler')->loadInclude('jpf_store', 'install');

    jpf_store_install();

    $draws_counts = $this->container->get('database')
      ->select(SchemaInterface::LOTTO_VERSIONS, 'lv')
      ->fields('lv', ['version', 'draws_count'])
      ->orderBy('version')
      ->execute()
      ?->fetchAllKeyed();

    $this->assertEquals(array_fill_keys(Versions::values(), 0), $draws_counts);
  }

}
