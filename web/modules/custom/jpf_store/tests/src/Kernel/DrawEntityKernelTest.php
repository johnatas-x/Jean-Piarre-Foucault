<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Kernel;

use Drupal\jpf_store\Entity\BallEntityBase;
use Drupal\jpf_store\Entity\Draw;
use Drupal\jpf_store\Enum\Balls;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(Draw::class)]
#[CoversClass(BallEntityBase::class)]
#[Group('Custom')]
#[TestDox('Store: Draw entity kernel')]
#[RunTestsInSeparateProcesses]
final class DrawEntityKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'locale', 'potx', 'drush_batch_bar', 'jpf_utils', 'jpf_store'];

  #[Test]
  #[TestDox('Draw entity type only has id as entity key, and version + balls base fields')]
  public function drawEntityTypeDefinition(): void {
    $definition = $this->container->get('entity_type.manager')->getDefinition('draw');

    $this->assertSame('id', $definition->getKey('id'));

    foreach (['version', ...array_map(static fn (Balls $ball): string => $ball->columnName(), Balls::cases())] as $field_name) {
      $this->assertFalse($definition->hasKey($field_name), "$field_name is not an entity key.");
    }

    $fields = $this->container->get('entity_field.manager')->getBaseFieldDefinitions('draw');
    $this->assertSame('string', $fields['version']->getType());

    foreach (Balls::cases() as $ball) {
      $this->assertSame('integer', $fields[$ball->columnName()]->getType());
    }
  }

}
