<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_charts\Kernel;

use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_charts\Services\ChartData;
use Drupal\jpf_store\Enum\Versions;
use Drupal\jpf_store\Services\SchemaInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(ChartData::class)]
#[Group('Custom')]
#[TestDox('Charts: ChartData kernel')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
final class ChartDataKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store', 'jpf_stats', 'jpf_algo', 'jpf_charts'];

  /**
   * {@inheritdoc}
   */
  protected function setUpEnvironment(): void {
    $this->installSchema('jpf_store', [SchemaInterface::LOTTO_DRAWS_TABLE]);
    $this->installSchema('jpf_stats', array_values(SchemaInterface::LOTTO_STATS_TABLES));
    $this->installSchema('jpf_algo', [Prediction::LOTTO_PREDICT_TABLE]);
    $database = $this->container->get('database');

    $ten_days_ago = new \DateTimeImmutable('today')->modify('-10 days')->format('Y/m/d');
    $stats = $database->insert(SchemaInterface::LOTTO_STATS_BALLS_TABLE)
      ->fields(['ball', 'count', 'last', 'frequency']);
    $stats->values([7, 12, $ten_days_ago, 4]);
    // No frequency (less than two outings) / never drawn: skipped.
    $stats->values([8, 1, $ten_days_ago, NULL]);
    $stats->values([9, 0, NULL, NULL]);
    $stats->execute();

    $draws = $database->insert(SchemaInterface::LOTTO_DRAWS_TABLE)
      ->fields(['id', 'version', 'year', 'month', 'day', 'which_draw', 'day_of_week', 'ball_1', 'ball_2', 'ball_3', 'ball_4', 'ball_5', 'ball_0']);
    $draws->values([1, 'v5', 2026, 12, 16, 1, 'MERCREDI', 1, 2, 3, 4, 5, 6]);
    $draws->values([2, 'v5', 2026, 12, 19, 1, 'SAMEDI', 10, 20, 30, 40, 49, 2]);
    $draws->values([3, 'v5', 2026, 12, 21, 1, 'LUNDI', 11, 22, 33, 44, 45, 9]);
    // First draw of the next version.
    $draws->values([4, 'v6', 2026, 12, 23, 1, 'MERCREDI', 1, 2, 3, 4, 5, 1]);
    $draws->execute();

    $predictions = $database->insert(Prediction::LOTTO_PREDICT_TABLE)
      ->fields(['draw_id', 'version', 'ball_1', 'ball_2', 'ball_3', 'ball_4', 'ball_5', 'ball_0']);
    $predictions->values([1, 'v5', 1, 2, 3, 4, 5, 6]);
    $predictions->values([2, 'v5', 10, 20, 31, 41, 48, 2]);
    $predictions->values([3, 'v5', 1, 2, 3, 4, 5, 1]);
    // Draw of another version (predicted before the version change): skipped.
    $predictions->values([4, 'v5', 1, 2, 3, 4, 5, 1]);
    // Next draw (not drawn yet): skipped.
    $predictions->values([5, 'v5', 1, 2, 3, 4, 5, 1]);
    $predictions->execute();
  }

  #[Test]
  #[TestDox('ballDelays() gives the days since the last outing and the average gap, balls without them skipped')]
  public function ballDelays(): void {
    $chart_data = $this->container->get(ChartData::class);
    $this->assertInstanceOf(ChartData::class, $chart_data);

    $this->assertSame(
      [['ball' => 7, 'elapsed' => 10, 'frequency' => 4]],
      $chart_data->ballDelays(SchemaInterface::LOTTO_STATS_BALLS_TABLE),
    );
    $this->assertSame([], $chart_data->ballDelays(SchemaInterface::LOTTO_STATS_LUCKY_TABLE));
    $this->assertSame([], $chart_data->ballDelays(SchemaInterface::LOTTO_DRAWS_TABLE), 'Stats tables only.');
  }

  #[Test]
  #[TestDox('predictionResults() compares the last predictions to their draw, oldest first')]
  public function predictionResults(): void {
    $chart_data = $this->container->get(ChartData::class);
    $this->assertInstanceOf(ChartData::class, $chart_data);

    $results = $chart_data->predictionResults(Versions::Fifth, 2);

    $this->assertSame([2, 3], array_column($results, 'draw_id'));
    $this->assertSame([2, 0], array_column($results, 'matches'));
    $this->assertSame([TRUE, FALSE], array_column($results, 'lucky'));
    $this->assertSame('2026-12-19', date('Y-m-d', $results[0]['date']));
    $this->assertSame(5, $chart_data->predictionResults(Versions::Fifth, 3)[0]['matches'], 'Exact grid.');
    $this->assertSame([], $chart_data->predictionResults(Versions::Fourth, 10));
  }

  #[Test]
  #[TestDox('ballCounts() gives the outings by ball, drawsNumbers() the complete draws of a version')]
  public function countsAndDraws(): void {
    $chart_data = $this->container->get(ChartData::class);
    $this->assertInstanceOf(ChartData::class, $chart_data);

    $this->assertSame(
      [['ball' => 7, 'count' => 12], ['ball' => 8, 'count' => 1], ['ball' => 9, 'count' => 0]],
      $chart_data->ballCounts(SchemaInterface::LOTTO_STATS_BALLS_TABLE),
    );
    $this->assertSame([], $chart_data->ballCounts(SchemaInterface::LOTTO_DRAWS_TABLE), 'Stats tables only.');
    $this->assertSame(
      [[1, 2, 3, 4, 5], [10, 20, 30, 40, 49], [11, 22, 33, 44, 45]],
      $chart_data->drawsNumbers(Versions::Fifth),
    );
    $this->assertSame([], $chart_data->drawsNumbers(Versions::Fourth));
    $dated_draws = $chart_data->datedDraws(Versions::Fifth);
    $this->assertSame('2026-12-16', date('Y-m-d', $dated_draws[0]['date']));
    $this->assertSame([1, 2, 3, 4, 5], $dated_draws[0]['numbers']);
    $this->assertSame(6, $dated_draws[0]['lucky']);
  }

}
