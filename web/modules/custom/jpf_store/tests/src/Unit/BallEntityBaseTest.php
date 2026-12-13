<?php

declare(strict_types=1);

namespace Drupal\Tests\jpf_store\Unit;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\jpf_store\Entity\BallEntityBase;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[CoversClass(BallEntityBase::class)]
#[Group('Custom')]
#[TestDox('Store: BallEntityBase unit')]
final class BallEntityBaseTest extends UnitTestCase {

  /**
   * Builds a ball entity whose fields hold the given string values.
   *
   * @param array<string, string> $values
   *   Field values keyed by field name, missing fields do not exist.
   *
   * @return \Drupal\jpf_store\Entity\BallEntityBase
   *   The entity.
   */
  private function buildEntity(array $values): BallEntityBase {
    $fields = [];

    foreach ($values as $field_name => $value) {
      $field = $this->createMock(FieldItemListInterface::class);
      $field->method('getString')->willReturn($value);
      $fields[$field_name] = $field;
    }

    return new class($fields) extends BallEntityBase {

      /**
       * The test entity constructor (no storage needed).
       *
       * @param array<string, \Drupal\Core\Field\FieldItemListInterface> $testFields
       *   The fields.
       */
      public function __construct(private readonly array $testFields) {}

      /**
       * {@inheritdoc}
       */
      public function get($field_name) {
        return $this->testFields[$field_name];
      }

      /**
       * {@inheritdoc}
       */
      public function hasField($field_name) {
        return isset($this->testFields[$field_name]);
      }

    };
  }

  #[Test]
  #[TestDox('balls() returns the sorted drawn balls of a 5 balls version')]
  public function ballsReturnsSortedBallsOfFiveBallsVersion(): void {
    $entity = $this->buildEntity([
      'version' => 'v5',
      'ball_1' => '45',
      'ball_2' => '3',
      'ball_3' => '27',
      'ball_4' => '12',
      'ball_5' => '8',
      'ball_6' => '',
      'ball_0' => '4',
    ]);

    $this->assertSame([3, 8, 12, 27, 45], $entity->balls());
  }

  #[Test]
  #[TestDox('balls() returns the 6 sorted balls of v1')]
  public function ballsReturnsSixBallsForFirstVersion(): void {
    $entity = $this->buildEntity([
      'version' => 'v1',
      'ball_1' => '33',
      'ball_2' => '32',
      'ball_3' => '42',
      'ball_4' => '16',
      'ball_5' => '15',
      'ball_6' => '49',
    ]);

    $this->assertSame([15, 16, 32, 33, 42, 49], $entity->balls());
  }

  #[Test]
  #[TestDox('lucky() returns the lucky ball as int')]
  public function luckyReturnsLuckyBall(): void {
    $this->assertSame(4, $this->buildEntity(['ball_0' => '4'])->lucky());
  }

  #[Test]
  #[TestDox('lucky() returns NULL when the lucky ball is empty or the field does not exist')]
  public function luckyReturnsNullWhenEmptyOrMissing(): void {
    $this->assertNull($this->buildEntity(['ball_0' => ''])->lucky());
    $this->assertNull($this->buildEntity([])->lucky());
  }

}
