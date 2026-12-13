<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_utils\Kernel;

/**
 * DB table assertions for kernel tests.
 *
 * Must be used in a \Drupal\KernelTests\KernelTestBase subclass.
 */
trait TableAssertionsTrait {

  /**
   * Asserts the table exists with the given columns.
   *
   * @param string $table
   *   The table name.
   * @param list<string> $columns
   *   The expected columns.
   */
  protected function assertTableHasColumns(string $table, array $columns): void {
    $schema = $this->container->get('database')->schema();
    $this->assertTrue($schema->tableExists($table), "Table $table exists.");

    foreach ($columns as $column) {
      $this->assertTrue($schema->fieldExists($table, $column), "Column $table.$column exists.");
    }
  }

}
