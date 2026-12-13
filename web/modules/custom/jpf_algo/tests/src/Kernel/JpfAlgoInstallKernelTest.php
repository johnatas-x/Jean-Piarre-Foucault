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
    ]);
    $this->assertTrue(
      $this->container->get('database')->schema()->indexExists(Prediction::LOTTO_PREDICT_TABLE, 'unique_cols'),
      'Unique key unique_cols exists.',
    );
  }

}
