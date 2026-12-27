<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_algo\Kernel;

use Drupal\jpf_algo\Entity\Prediction;
use Drupal\jpf_store\Enum\Balls;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(Prediction::class)]
#[Group('Custom')]
#[TestDox('Algo: Prediction entity kernel')]
#[RunTestsInSeparateProcesses]
final class PredictionEntityKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store', 'jpf_stats', 'jpf_algo'];

  #[Test]
  #[TestDox('Prediction entity type only has id as entity key, a draw_id integer and a weights JSON base field')]
  public function predictionEntityTypeDefinition(): void {
    $definition = $this->container->get('entity_type.manager')->getDefinition('prediction');

    $this->assertSame('id', $definition->getKey('id'));

    foreach (['draw_id', 'version', ...array_map(static fn (Balls $ball): string => $ball->columnName(), Balls::cases())] as $field_name) {
      $this->assertFalse($definition->hasKey($field_name), "$field_name is not an entity key.");
    }

    $fields = $this->container->get('entity_field.manager')->getBaseFieldDefinitions('prediction');
    $this->assertSame('integer', $fields['draw_id']->getType());
    $this->assertArrayHasKey('version', $fields);
    $this->assertSame('string_long', $fields['weights']->getType());
  }

}
