<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Kernel;

use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_store\Enum\Balls;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\jpf_utils\Kernel\TableAssertionsTrait;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('Custom')]
#[TestDox('Algo: Install hooks kernel')]
#[CoversFunction('jpf_algo_schema')]
#[CoversFunction('jpf_algo_update_12001')]
#[RunTestsInSeparateProcesses]
final class JpfAlgoInstallKernelTest extends KernelTestBase {

  use TableAssertionsTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store', 'jpf_stats', 'jpf_algo'];

  #[Test]
  #[TestDox('hook_schema() creates lotto_prediction table with all columns and unique key')]
  public function schemaCreatesPredictionTable(): void {
    $this->installSchema('jpf_algo', [Prediction::LOTTO_PREDICT_TABLE]);

    $this->assertTableHasColumns(Prediction::LOTTO_PREDICT_TABLE, [
      'id',
      'draw_id',
      'version',
      ...array_map(static fn (Balls $ball): string => $ball->columnName(), Balls::cases()),
      'weights',
    ]);
    $this->assertTrue(
      $this->container->get('database')->schema()->indexExists(Prediction::LOTTO_PREDICT_TABLE, 'unique_cols'),
      'Unique key unique_cols exists.',
    );
  }

  #[Test]
  #[TestDox('hook_update_12001() installs the weights field and its column on existing sites')]
  public function update12001AddsWeights(): void {
    $this->installEntitySchema('prediction');
    $schema = $this->container->get('database')->schema();
    $update_manager = $this->container->get('entity.definition_update_manager');
    $weights = $this->container->get('entity_field.manager')->getFieldStorageDefinitions('prediction')['weights'];
    // Before the update: neither column nor installed definition.
    $schema->dropField(Prediction::LOTTO_PREDICT_TABLE, 'weights');
    $this->container->get('entity.last_installed_schema.repository')->deleteLastInstalledFieldStorageDefinition($weights);
    $this->assertArrayHasKey('prediction', $update_manager->getChangeList());

    $this->container->get('module_handler')->loadInclude('jpf_algo', 'install');
    jpf_algo_update_12001();

    $this->assertTrue($schema->fieldExists(Prediction::LOTTO_PREDICT_TABLE, 'weights'));
    $this->assertArrayNotHasKey('prediction', $update_manager->getChangeList());
  }

}
