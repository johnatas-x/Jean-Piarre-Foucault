<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Kernel;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_algo\Services\PredictionSaver;
use Drupal\jpf_store\Enum\Versions;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(PredictionSaver::class)]
#[Group('Custom')]
#[TestDox('Algo: PredictionSaver kernel')]
#[RunTestsInSeparateProcesses]
final class PredictionSaverKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store', 'jpf_stats', 'jpf_algo'];

  #[Test]
  #[TestDox('save() keeps one prediction per draw (replaced), other draws untouched')]
  public function saveReplacesPredictionOfDraw(): void {
    $this->installSchema('jpf_algo', [Prediction::LOTTO_PREDICT_TABLE]);
    $saver = $this->container->get(PredictionSaver::class);
    $this->assertInstanceOf(PredictionSaver::class, $saver);

    $saver->save(Versions::Fifth, 41, [1, 2, 3, 4, 5], 6);
    $saver->save(Versions::Fifth, 42, [3, 12, 25, 33, 41], 7);
    // Same draw again (e.g. double submit): replaced.
    $saver->save(Versions::Fifth, 42, [4, 13, 26, 34, 42], 8);

    $rows = $this->container->get('database')
      ->select(Prediction::LOTTO_PREDICT_TABLE, 'p')
      ->fields('p', ['draw_id', 'version', 'ball_1', 'ball_5', 'ball_0'])
      ->orderBy('draw_id')
      ->execute()
      ?->fetchAll(FetchAs::Associative);

    $this->assertEquals([
      ['draw_id' => 41, 'version' => 'v5', 'ball_1' => 1, 'ball_5' => 5, 'ball_0' => 6],
      ['draw_id' => 42, 'version' => 'v5', 'ball_1' => 4, 'ball_5' => 42, 'ball_0' => 8],
    ], $rows);
  }

  #[Test]
  #[TestDox('save() stores the weights, read back by the Prediction entity (none: NULL)')]
  public function saveStoresWeights(): void {
    $this->installSchema('jpf_algo', [Prediction::LOTTO_PREDICT_TABLE]);
    $saver = $this->container->get(PredictionSaver::class);
    $this->assertInstanceOf(PredictionSaver::class, $saver);
    $weights = ['balls' => ['day' => 0.25, 'delay' => 0.75], 'lucky' => ['day' => 1.0, 'recent' => 0.0]];

    $saver->save(Versions::Fifth, 41, [1, 2, 3, 4, 5], 6, $weights);
    $saver->save(Versions::Fifth, 42, [3, 12, 25, 33, 41], 7);

    $weights_by_draw = [];

    foreach ($this->container->get('entity_type.manager')->getStorage('prediction')->loadMultiple() as $prediction) {
      $this->assertInstanceOf(Prediction::class, $prediction);
      $weights_by_draw[(int) $prediction->get('draw_id')->getString()] = $prediction->weights();
    }

    $this->assertSame([41 => $weights, 42 => NULL], $weights_by_draw);
  }

}
