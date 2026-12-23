<?php

declare(strict_types=1);

namespace Drupal\jpf_store\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\jpf_store\Enum\Balls;
use Drupal\jpf_store\Enum\Versions;

/**
 * Base entity for entities based on balls data.
 */
abstract class BallEntityBase extends ContentEntityBase {

  /**
   * Gets the number of the lucky ball.
   *
   * @return int|null
   *   The number, NULL if empty.
   */
  #[\NoDiscard]
  public function lucky(): ?int {
    return $this->intValue(Balls::Lucky->columnName());
  }

  /**
   * Gets the numbers of the classic balls, sorted.
   *
   * @return list<int|null>
   *   The balls.
   */
  #[\NoDiscard]
  public function balls(): array {
    $balls = [];
    $balls_number = Versions::from($this->get('version')->getString())->drawnBalls();

    for ($ball_num = 0; $ball_num < $balls_number; $ball_num++) {
      $balls[] = $this->intValue(Balls::classicBalls()[$ball_num]->columnName());
    }

    sort($balls);

    return $balls;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['version'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Version'))
      ->setRequired(TRUE);

    // The complementary and lucky balls share their field (lucky ball label).
    foreach (Balls::cases() as $ball) {
      $fields[$ball->columnName()] = BaseFieldDefinition::create('integer')
        ->setLabel($ball->label())
        ->setRequired(FALSE);
    }

    return $fields;
  }

  /**
   * Gets the integer value of a field, NULL if empty.
   *
   * @param string $field_name
   *   The field name.
   *
   * @return int|null
   *   The int value or NULL.
   */
  private function intValue(string $field_name): ?int {
    return $this->hasField($field_name) && !empty($this->get($field_name)->getString())
      ? (int) $this->get($field_name)->getString()
      : NULL;
  }

}
